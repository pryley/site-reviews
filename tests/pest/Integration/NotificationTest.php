<?php

use GeminiLabs\SiteReviews\Commands\SendNotification;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Modules\Console;
use GeminiLabs\SiteReviews\Modules\Discord;
use GeminiLabs\SiteReviews\Modules\Slack;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\interceptHttp;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\sentJson;
use function GeminiLabs\SiteReviews\Tests\sentMail;
use function GeminiLabs\SiteReviews\Tests\sentTo;

/*
 * What goes out when a review comes in.
 *
 * Five independent recipients are possible — administrator, the page author, a typed-in list of
 * addresses, a Discord channel, a Slack channel — chosen by one setting, general.notifications.
 *
 * The webhooks POST the review (reviewer's name, email, IP) to a third party, so nothing here may
 * reach the network (bootstrap.php's blockHttpRequests() enforces it), and the payload is worth
 * asserting because it is personal data leaving the site. Slack and Discord read their webhook from
 * settings at construction, so the setting must be written before the module is resolved (the
 * container does not cache them).
 *
 * Note the ORDER: the review is created BEFORE interceptHttp() is armed. Creating a review makes
 * its own request — Avatar::generate() asks secure.gravatar.com whether the reviewer has a gravatar
 * — and an interceptor armed first would record it as a notification and answer 200, changing the
 * avatar too. Armed second, that request falls through to blockHttpRequests() and returns a
 * WP_Error: no gravatar, use the fallback.
 */

beforeEach(function () {
    resetPluginState();
    glsr(Console::class)->clear();
});

function notifyBy(array $types): void
{
    glsr(OptionManager::class)->set('settings.general.notifications', $types);
}

/*
 * Who is told.
 */

test('a site that has asked for no notifications gets none', function () {
    $review = createReview();
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect(sentMail())->toBeEmpty();
    expect($http)->toHaveCount(0);
});

test('the administrator is told, at the address wordpress has for them', function () {
    notifyBy(['admin']);

    (new SendNotification(createReview()))->handle();

    expect(sentMail())->toHaveCount(1);
    expect(sentTo())->toBe([get_option('admin_email')]);
});

test('the author of the page a review is about is told', function () {
    // The point of the `author` recipient: on a multi-author site the person who wrote
    // the page is the person who wants to know it has been reviewed, and they are not
    // necessarily the administrator.
    $author = createUser(['user_email' => 'author@example.org', 'role' => 'author']);
    $postId = createPost(['post_author' => $author]);
    notifyBy(['author']);

    (new SendNotification(createReview(['assigned_posts' => $postId])))->handle();

    expect(sentTo())->toBe(['author@example.org']);
});

test('a review about nothing in particular has no author to tell', function () {
    notifyBy(['author']);

    (new SendNotification(createReview()))->handle(); // assigned to no page

    expect(sentMail())->toBeEmpty(); // no recipient, so Email::validate() refuses it
    expect(glsr(Console::class)->get())->toContain('missing the recipient');
});

test('the addresses somebody typed in are told, however they separated them', function () {
    // The field says "separate multiple emails with a comma", and people use semicolons
    // and spaces anyway. All three are accepted rather than silently producing one
    // long invalid address.
    notifyBy(['custom']);
    glsr(OptionManager::class)->set(
        'settings.general.notification_email',
        'one@example.org, two@example.org;three@example.org four@example.org'
    );

    (new SendNotification(createReview()))->handle();

    expect(sentTo())->toBe([
        'one@example.org', 'two@example.org', 'three@example.org', 'four@example.org',
    ]);
});

test('nobody is told twice', function () {
    // The administrator's address typed into the custom list as well is one email, not
    // two.
    notifyBy(['admin', 'custom']);
    glsr(OptionManager::class)->set('settings.general.notification_email', get_option('admin_email'));

    (new SendNotification(createReview()))->handle();

    expect(sentTo())->toBe([get_option('admin_email')]);
});

test('the recipients can be changed by a filter', function () {
    notifyBy(['admin']);
    add_filter('site-reviews/notification/emails', fn () => ['someone@example.org']);

    (new SendNotification(createReview()))->handle();

    expect(sentTo())->toBe(['someone@example.org']);
});

/*
 * What it says.
 */

test('the template tags in the notification body are replaced with the review', function () {
    // The command interpolates its own message before handing it to Email, which only wraps
    // it. Get that wrong and the tags go out to the recipient verbatim, as {review_title}.
    notifyBy(['admin']);
    glsr(OptionManager::class)->set('settings.general.notification_message', '{review_title} got {review_rating} stars.');

    (new SendNotification(createReview(['rating' => 4, 'title' => 'The Widget'])))->handle();

    expect(sentMail()[0]['message'])
        ->toContain('The Widget got 4 stars.')
        ->not->toContain('{review_title}')
        ->not->toContain('{review_rating}');
});

/*
 * What it is called.
 */

test('the subject says the rating, and the site it came from', function () {
    notifyBy(['admin']);

    (new SendNotification(createReview(['rating' => 4])))->handle();

    expect(sentMail()[0]['subject'])
        ->toContain('New 4-star review')
        ->toContain(get_option('blogname'));
});

test('the subject says what the review is of, when it is of something', function () {
    notifyBy(['admin']);
    $postId = createPost(['post_title' => 'The Widget']);

    (new SendNotification(createReview(['rating' => 5, 'assigned_posts' => $postId])))->handle();

    expect(sentMail()[0]['subject'])->toContain('New 5-star review of The Widget');
});

test('the subject can be changed by a filter', function () {
    notifyBy(['admin']);
    add_filter('site-reviews/notification/title', fn () => 'Something happened');

    (new SendNotification(createReview()))->handle();

    expect(sentMail()[0]['subject'])->toBe('Something happened');
});

/*
 * Discord.
 */

function discordWebhook(): string
{
    $webhook = 'https://discord.com/api/webhooks/1/abc';
    glsr(OptionManager::class)->set('settings.general.notification_discord', $webhook);

    return $webhook;
}

test('discord is not sent to without a webhook to send to, and the console says so', function () {
    // The notification type can be ticked without the URL ever being pasted in. Silence
    // would leave somebody waiting for a message that is never coming.
    notifyBy(['discord']);
    $review = createReview();
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect($http)->toHaveCount(0);
    expect(glsr(Console::class)->get())->toContain('Discord notification was not sent: missing webhook');
});

test('a discord notification carries the review, and where to act on it', function () {
    notifyBy(['discord']);
    $webhook = discordWebhook();
    $review = createReview([
        'content' => 'It worked.',
        'email' => 'jane@example.org',
        'is_approved' => false,
        'ip_address' => '127.0.0.1',
        'name' => 'Jane',
        'rating' => 4,
        'title' => 'Very good',
    ]);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect($http)->toHaveCount(1);
    expect($http[0]['url'])->toBe($webhook);
    expect($http[0]['args']['headers']['Content-Type'])->toBe('application/json');

    $payload = sentJson($http);
    $embed = $payload['embeds'][0];

    expect($payload['content'])->toContain('New 4-star review');
    expect($embed['title'])->toBe('Very good');
    expect($embed['description'])->toContain('★★★★☆')->toContain('It worked.');
    expect($embed['color'])->toBeInt(); // DiscordDefaults turns the hex into the integer Discord wants

    // the reviewer's name, email address and IP go to Discord. That is the feature, and
    // it is also the reason to assert on the payload at all.
    $fields = array_column($embed['fields'], 'value', 'name');
    expect($fields['Name'])->toBe('Jane')
        ->and($fields['Email'])->toBe('jane@example.org')
        ->and($fields['IP Address'])->toBe($review->ip_address);

    // the moderation links are the reason to send it at all: an unapproved review can
    // be approved from the Discord message
    $links = end($embed['fields'])['value'];
    expect($links)->toContain('Approve Review')->toContain('Edit Review');
});

test('a discord notification escapes the markdown of what a visitor typed and pings nobody', function () {
    notifyBy(['discord']);
    discordWebhook();
    $post = createPost(['post_title' => 'Post](https://evil.example) [click']);
    $review = createReview([
        'assigned_posts' => [$post],
        'content' => '*bold* _it_ ~s~ `code` ||spoiler|| # heading - list > quote @everyone <@U123> [x](https://evil.example)',
        'name' => 'Jane *Doe* _x_ ~y~',
        'title' => '__Title__ ~~gone~~',
    ]);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    $payload = sentJson($http);
    $embed = $payload['embeds'][0];
    $fields = array_column($embed['fields'], 'value', 'name');
    $parts = explode("\n\n", $embed['description']);
    $content = end($parts);
    expect($payload['allowed_mentions'])->toBe(['parse' => []])
        ->and($embed['title'])->toBe('\_\_Title\_\_ \~\~gone\~\~')
        ->and($content)->toBe('\*bold\* \_it\_ \~s\~ \`code\` \|\|spoiler\|\| \# heading \- list \> quote @everyone <@U123\> \[x\]\(https://evil.example\)')
        ->and($embed['description'])->toContain('Review of [Post\]\(https://evil.example\) \[click]('.get_permalink($post).')')
        ->and($fields['Name'])->toBe('Jane \*Doe\* \_x\_ \~y\~');
    foreach (['title' => $embed['title'], 'content' => $content, 'name' => $fields['Name']] as $what => $text) {
        expect(preg_replace('/\\\\./', '', $text))->not->toMatch('/[\\\\*_~`|#\-\[\]()>]/', $what); // every markdown character is escaped
    }
});

test('an approved review is not offered for approval again', function () {
    notifyBy(['discord']);
    discordWebhook();
    $review = createReview(['is_approved' => true]);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    $fields = sentJson($http)['embeds'][0]['fields'];
    $links = end($fields)['value'];

    expect($links)->not->toContain('Approve Review')
        ->and($links)->toContain('Edit Review');
});

test('a review too long for discord is cut short rather than rejected', function () {
    // Discord refuses an embed description over 2000 characters outright, so a long
    // review would mean no notification at all instead of a truncated one.
    notifyBy(['discord']);
    discordWebhook();
    $review = createReview(['content' => str_repeat('a', 3000)]);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    $description = sentJson($http)['embeds'][0]['description'];

    expect(mb_strlen($description))->toBeLessThanOrEqual(2000); // 1999 characters, and the ellipsis
    expect($description)->toEndWith('…');
});

test('a review with no title still has a title in discord', function () {
    notifyBy(['discord']);
    discordWebhook();
    $review = createReview(['title' => '']);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect(sentJson($http)['embeds'][0]['title'])->toBe('(no title)');
});

/*
 * Slack.
 */

function slackWebhook(): string
{
    $webhook = 'https://hooks.slack.com/services/T/B/x';
    glsr(OptionManager::class)->set('settings.general.notification_slack', $webhook);

    return $webhook;
}

test('slack is not sent to without a webhook to send to, and the console says so', function () {
    notifyBy(['slack']);
    $review = createReview();
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect($http)->toHaveCount(0);
    expect(glsr(Console::class)->get())->toContain('Slack notification was not sent: missing webhook');
});

test('a slack notification carries the review, and where to act on it', function () {
    notifyBy(['slack']);
    $webhook = slackWebhook();
    $review = createReview([
        'content' => 'It worked.',
        'email' => 'jane@example.org',
        'is_approved' => false,
        'ip_address' => '127.0.0.1',
        'name' => 'Jane',
        'rating' => 4,
        'title' => 'Very good',
    ]);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect($http[0]['url'])->toBe($webhook);

    $blocks = sentJson($http)['blocks'];
    $fields = wp_json_encode($blocks[3]['fields'], JSON_UNESCAPED_UNICODE);

    expect(array_column($blocks, 'type'))->toBe(['header', 'section', 'section', 'section', 'actions']);
    expect($blocks[0]['text']['text'])->toContain('New 4-star review');
    expect($blocks[1]['text']['text'])->toContain('*Very good*')->toContain('★★★★☆');
    expect($blocks[2]['text']['text'])->toBe('It worked.');
    expect($fields)->toContain('*Name:* Jane')
        ->toContain('*Email:* jane@example.org')
        ->toContain('*IP Address:* '.$review->ip_address);
    expect(array_column($blocks[4]['elements'], 'url'))->toHaveCount(2); // approve and edit
});

test('a slack link to the reviewed post keeps the title as text, whatever it holds', function () {
    notifyBy(['slack']);
    slackWebhook();
    $post = createPost(['post_title' => 'Post|x > y']);
    $review = createReview(['assigned_posts' => [$post], 'content' => 'Fine.']);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    $blocks = sentJson($http)['blocks'];
    expect($blocks[2]['text']['text'])->toBe('Review of <'.get_permalink($post).'|Post&#124;x &gt; y>')
        ->and(Slack::escaped('a & b < c > d | e'))->toBe('a &amp; b &lt; c &gt; d &#124; e');
});

test('a slack notification leaves out the blocks it has nothing to put in', function () {
    // Slack rejects a section with an empty text field, so a review with no content
    // must not produce an empty content section — the block is dropped instead.
    notifyBy(['slack']);
    slackWebhook();
    $review = createReview(['content' => '  ', 'is_approved' => true]);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    $blocks = sentJson($http)['blocks'];

    // What is left is the header, the title, the fields — which is also a `section` —
    // and the actions. The content section is the one that is gone.
    expect(array_column($blocks, 'type'))->toBe(['header', 'section', 'section', 'actions']);
    expect($blocks[2])->toHaveKey('fields');
    expect($blocks[3]['elements'])->toHaveCount(1); // and only the edit button
});

test('a slack notification can be rewritten wholesale by a filter', function () {
    notifyBy(['slack']);
    slackWebhook();
    add_filter('site-reviews/slack/notification', fn () => ['text' => 'Replaced.']);
    $review = createReview();
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect(sentJson($http))->toBe(['text' => 'Replaced.']);
});

test('a webhook that refuses the notification is logged, not thrown', function () {
    // A dead webhook must not take the review submission down with it — the visitor has
    // already been told their review was received.
    slackWebhook();
    $review = createReview();
    add_filter('pre_http_request', fn () => new WP_Error('http_request_failed', 'Could not resolve host'), 10);

    $sent = glsr(Slack::class)->compose($review, ['header' => 'x'])->send();

    expect($sent)->toBeFalse();
    expect(glsr(Console::class)->get())->toContain('Could not resolve host');
});

/*
 * Both webhooks are sent when both are asked for.
 */

test('a site can tell discord and slack and everybody else at once', function () {
    notifyBy(['admin', 'discord', 'slack']);
    discordWebhook();
    slackWebhook();
    $review = createReview();
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect(sentMail())->toHaveCount(1);
    expect(array_column($http->getArrayCopy(), 'url'))->toBe([
        'https://discord.com/api/webhooks/1/abc',
        'https://hooks.slack.com/services/T/B/x',
    ]);
});

test('the webhooks are composed for the review they are about, and not the one before', function () {
    // Discord and Slack are stateful — compose() sets $this->review and send() reads it.
    // Two reviews notified in the same request must not both go out as the first one.
    discordWebhook();
    $one = createReview(['title' => 'The first']);
    $two = createReview(['title' => 'The second']);
    $http = interceptHttp();

    // One instance composes both, so the second compose() must replace the first review.
    $discord = glsr(Discord::class);
    $discord->compose($one, ['header' => 'a'])->send();
    $discord->compose($two, ['header' => 'b'])->send();

    expect(sentJson($http, 0)['embeds'][0]['title'])->toBe('The first');
    expect(sentJson($http, 1)['embeds'][0]['title'])->toBe('The second');
});

test('slack is sent the stored text of a review and discord the text as the reviewer typed it', function () {
    // Slack decodes the three characters the stored value encodes (&, < and >) and reads a raw
    // bracket as a control sequence; Discord shows the characters it is sent, its markdown escaped.
    $typed = 'Fish & Chips > all, 5 < 6, I <3 it';
    $stored = 'Fish &amp; Chips &gt; all, 5 &lt; 6, I &lt;3 it';
    notifyBy(['discord', 'slack']);
    discordWebhook();
    slackWebhook();
    $review = createReview(['content' => $typed, 'rating' => 4, 'title' => $typed]);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    expect($http)->toHaveCount(2);
    $discord = wp_json_encode(sentJson($http, 0), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $slack = wp_json_encode(sentJson($http, 1), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    expect(sentJson($http, 0)['embeds'][0]['title'])->toBe(Discord::escaped($typed))
        ->and(sentJson($http, 0)['embeds'][0]['description'])->toContain(Discord::escaped($typed))
        ->and($discord)->not->toContain('&amp;')
        ->and(substr_count($slack, $stored))->toBe(2)
        ->and($slack)->not->toContain('<3');
});

test('a hostile review reaches slack and discord with no tag', function () {
    notifyBy(['discord', 'slack']);
    discordWebhook();
    slackWebhook();
    $review = createReview(['content' => '<img src=x onerror=alert(1)>x &lt;b&gt; <a href="javascript:alert(1)">l</a> <script>alert(2)</script> & <3', 'rating' => 1, 'title' => '<img src=x onerror=alert(1)>x &lt;b&gt; <a href="javascript:alert(1)">l</a> <script>alert(2)</script> & <3']);
    $http = interceptHttp();

    (new SendNotification($review))->handle();

    $payloads = wp_json_encode([sentJson($http, 0), sentJson($http, 1)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    expect($http)->toHaveCount(2)
        ->and($payloads)->not->toContain('<img')
        ->and($payloads)->not->toContain('<a ')
        ->and($payloads)->not->toContain('<script')
        ->and($payloads)->not->toContain('alert') // a script goes with its words
        ->and($payloads)->toContain('x &lt;b&gt; l &amp; &lt;3') // Slack: the words of the tags, and the tag typed as entities as text
        ->and($payloads)->toContain('x <b\\\\> l & <3'); // Discord: the same, its markdown escaped
});

