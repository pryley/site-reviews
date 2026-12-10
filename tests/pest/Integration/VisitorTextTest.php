<?php

use GeminiLabs\SiteReviews\Commands\Review\ToggleStatus;
use GeminiLabs\SiteReviews\Commands\SendNotification;
use GeminiLabs\SiteReviews\Commands\Verification\SendVerificationEmail;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Modules\Console;
use GeminiLabs\SiteReviews\Modules\Honeypot;
use GeminiLabs\SiteReviews\Modules\Html\Template;
use GeminiLabs\SiteReviews\Modules\Schema;
use GeminiLabs\SiteReviews\Overrides\ReviewsListTable;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Tests\SubmitsReviews;
use GeminiLabs\SiteReviews\Widgets\SiteReviewsWidget;
use GeminiLabs\SiteReviews\Widgets\SiteReviewWidget;

use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\restRequest;
use function GeminiLabs\SiteReviews\Tests\sentMail;

uses(SubmitsReviews::class);

/*
 * What a visitor types into the review form is text. However it is written, the page that shows
 * the review has the elements and attributes it has for a review of plain words, and no others.
 *
 * Each value is submitted as a logged-out visitor in the title, the review and the name, then
 * the review is rendered by the shortcodes and the block with excerpts on and off. The markup
 * is compared with that of the same review written in plain words.
 */

beforeEach(function () {
    resetPluginState();
    $this->setUpSubmitsReviews();
    wp_set_current_user(0);
});

// the name of every tag and of each of its attributes, in document order
function markupOf(string $html): array
{
    $markup = [];
    $tags = new WP_HTML_Tag_Processor($html);
    while ($tags->next_tag()) {
        $attributes = $tags->get_attribute_names_with_prefix('') ?? [];
        sort($attributes);
        $markup[] = trim($tags->get_tag().' '.implode(' ', $attributes));
    }
    return $markup;
}

// a tag whose entities are encoded again and again, as decimal references
function encodedDeep(string $value, int $times): string
{
    for ($i = 0; $i < $times; ++$i) {
        $value = strtr($value, ['&' => '&#38;', '"' => '&#34;', '<' => '&#60;', '>' => '&#62;']);
    }
    return $value;
}

dataset('typed', [
    'a double quote' => ['He said "hello" and left'],
    'a less-than sign' => ['Five < six and six > five'],
    'a tag' => ['<em data-typed="1">word</em>'],
    'a tag with an event' => ['<strong onmouseover="typed()">word</strong>'],
    'a link with a title to a script' => ['<a href="javascript:typed()" title="typed">word</a>'],
    'an image' => ['<img src="typed.png" onerror="typed()">'],
    'a tag encoded eight times' => [encodedDeep('<em data-typed="1">word</em>', 8)],
    'a tag inside a tag' => ['<em da<em>ta-typed="1">word</em>'],
    'a tag with a space after its bracket' => ['< em data-typed="1">word</em>'],
    'a tag with a vertical tab after its bracket' => ["<\x0Bstrong data-typed=\"1\">word</strong>"],
    'braces' => ['{site_title} and {{ review_id }}'],
    'doubled square brackets' => ['[[site_reviews]] and [site_reviews_form]'],
    'the character an excerpt once marked a tag with' => ['one ⍈ two <em class="⍈">three</em>'],
    'an encoded tag' => ['&lt;img src=x onerror=alert(1)&gt;'],
    'a tag encoded twice' => ['&amp;lt;img src=x onerror=alert(1)&amp;gt;'],
    'two dropped tags that leave a tag' => ['<<b>img src=x onerror=1>'],
    'a link to a script' => ['<a href="javascript:alert(1)">click</a>'],
    'a script with text after it' => ['<script>alert(1)</script>after'],
    'a script inside a style' => ['<style><script></style>hello<img src=x onerror=alert(1)></script>'],
    'a script name inside a link title' => ['<a href="x" title="<script>">one</a> text </script> more'],
    'a zero-width space in a tag name' => ["<scr\u{200B}ipt>alert(1)</scr\u{200B}ipt>"],
    'a right-to-left override' => ["\u{202E}<img src=x onerror=alert(1)>"],
]);

// WordPress 7.2 removes the text after an svg, a math or a noscript tag and WordPress 7.1 keeps it
dataset('typed and cut', [
    'a comparison' => ['price<expected by far'],
    'an unfinished title tag' => ['the <title of the book'],
    'an svg with an event' => ['<svg onload=alert(1)>'],
    'the mathml trick' => ['<math><mglyph><style><img src=x onerror=alert(1)></style></mglyph></math>'],
    'the noscript trick' => ['<noscript><p title="</noscript><img src=x onerror=alert(1)>">'],
]);

// the markup of a plain review and of a review with $typed in $field, in each place a review is printed
$markupOfTyped = function (string $typed, string $field): array {
    $words = str_repeat('word ', 60); // longer than an excerpt
    $submit = function (string $value) use ($field, $words): int {
        $values = $this->request([
            'content' => "A review of plain words. {$words}",
            'email' => 'visitor@example.org',
            'name' => 'Visitor',
            'rating' => 5,
            'terms' => 1,
            'title' => 'A title',
            $field => match ($field) {
                'content' => "{$value} {$words}",
                'title' => "{$value} word", // an empty title prints no heading
                default => $value, // the words don't fit in a name
            },
        ]);
        unset($values['form_id']);
        $values[glsr(Honeypot::class)->hash('')] = '';
        return (int) $this->assertJsonSuccess($values)->data->review->ID;
    };
    $render = function (int $reviewId): array { // the review is the only one on the site
        $markup = [];
        foreach (['yes', 'no'] as $excerpts) {
            glsr(OptionManager::class)->set('settings.reviews.excerpts', $excerpts);
            $list = do_shortcode('[site_reviews]');
            expect($list)->toContain('id="review-'.$reviewId.'"'); // the review is on the page
            $markup[] = markupOf($list);
            $markup[] = markupOf(do_shortcode('[site_review post_id="'.$reviewId.'"]'));
            $markup[] = markupOf(do_blocks('<!-- wp:site-reviews/reviews /-->'));
        }
        wp_delete_post($reviewId, true);
        return $markup;
    };

    return [$render($submit('plain')), $render($submit($typed))];
};

test('a review shows what a visitor typed as text', function (string $typed, string $field) use ($markupOfTyped) {
    [$plain, $shown] = $markupOfTyped->call($this, $typed, $field);

    expect($shown)->toBe($plain);
})->with('typed')->with(['content', 'name', 'title']);

test('a tag that takes the text after it adds no tag to the review', function (string $typed, string $field) use ($markupOfTyped) {
    [$plain, $shown] = $markupOfTyped->call($this, $typed, $field);

    $tags = array_merge(...$plain); // a review with less text prints fewer tags
    foreach ($shown as $markup) {
        expect(array_diff($markup, $tags))->toBe([]);
    }
})->with('typed and cut')->with(['content', 'name', 'title']);

test('a field sent as a list where text is expected adds nothing to the page', function (string $field) {
    $values = $this->request([
        'content' => 'A review of plain words.',
        'email' => 'visitor@example.org',
        'name' => 'Visitor',
        'rating' => 5,
        'terms' => 1,
        'title' => 'A title',
        $field => ['key' => '<em data-typed="1">word</em>'],
    ]);
    unset($values['form_id']);
    $values[glsr(Honeypot::class)->hash('')] = '';

    $this->performAjaxRequest($values); // refused or accepted, either way

    expect(do_shortcode('[site_reviews]'))->not->toContain('data-typed');
})->with(['content', 'name', 'title']);

test('a review reaches the REST API and the submission response as it is stored, encoded for a page', function () {
    // The stored value is encoded for an HTML document; the REST API sends text.
    $typed = 'Fish & Chips > all, 5 < 6, I <3 it';
    $values = $this->request([
        'content' => $typed,
        'email' => 'visitor@example.org',
        'name' => 'Visitor',
        'rating' => 5,
        'terms' => 1,
        'title' => $typed,
    ]);
    unset($values['form_id']);
    $values[glsr(Honeypot::class)->hash('')] = '';
    $submitted = $this->assertJsonSuccess($values)->data->review;
    expect($submitted->title)->toBe('Fish &amp; Chips &gt; all, 5 &lt; 6, I &lt;3 it') // as it is stored
        ->and($submitted->content)->toBe('Fish &amp; Chips &gt; all, 5 &lt; 6, I &lt;3 it');

    wp_set_current_user(1);
    $review = GeminiLabs\SiteReviews\Tests\restRequest('GET', '/site-reviews/v1/reviews/'.$submitted->ID)->get_data();
    expect($review['title'])->toBe('Fish &amp; Chips &gt; all, 5 &lt; 6, I &lt;3 it') // as it is stored
        ->and($review['content'])->toBe('Fish &amp; Chips &gt; all, 5 &lt; 6, I &lt;3 it');
});

test('a review created and updated over the REST API shows what was sent as text', function (string $typed) {
    wp_set_current_user(GeminiLabs\SiteReviews\Tests\createUser(['role' => 'administrator']));
    $plain = 'plain '.str_repeat('word ', 60);
    $render = function (int $reviewId): array {
        $markup = [];
        foreach (['yes', 'no'] as $excerpts) {
            glsr(OptionManager::class)->set('settings.reviews.excerpts', $excerpts);
            $markup[] = markupOf(do_shortcode('[site_review post_id="'.$reviewId.'"]'));
        }
        return $markup;
    };
    $create = fn (string $content, string $title) => (int) GeminiLabs\SiteReviews\Tests\restRequest('POST', '/site-reviews/v1/reviews', [
        'content' => $content, 'email' => 'rest@example.org', 'name' => 'Rest', 'rating' => 4, 'title' => $title,
    ])->get_data()['id'];

    $control = $create($plain, 'A title');
    $created = $create("{$typed} {$plain}", "{$typed} title");
    expect($render($created))->toBe($render($control));

    $updated = GeminiLabs\SiteReviews\Tests\restRequest('PUT', '/site-reviews/v1/reviews/'.$control, ['content' => "{$typed} {$plain}", 'title' => "{$typed} title"]);
    expect($updated->get_status())->toBe(200)
        ->and($render($control))->toBe($render($created));
})->with('typed');

test('a review stored by an earlier version shows the text it showed before', function (string $stored, string $shown) {
    // 8.3.8 stored characters, with the entities WordPress's kses added for a visitor and the
    // tags an administrator typed. The new render reads those rows too.
    global $wpdb;
    $review = createReview(['content' => 'placeholder', 'title' => 'placeholder']);
    $wpdb->update($wpdb->posts, ['post_content' => $stored, 'post_title' => $stored], ['ID' => $review->ID]);
    clean_post_cache($review->ID);
    wp_cache_flush();
    glsr(OptionManager::class)->set('settings.reviews.excerpts', 'no');

    $html = do_shortcode('[site_review post_id="'.$review->ID.'"]');

    expect(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'))->toContain($shown)
        ->and($html)->not->toContain('x.png')
        ->and($html)->not->toContain('<b>')
        ->and($html)->not->toContain('href="https://x.com"');
})->with([
    'characters from an administrator' => ['Fish & Chips, 5 < 6, I <3 it', 'Fish & Chips, 5 < 6, I <3 it'],
    'the entities kses added for a visitor' => ['Fish &amp; Chips, 5 &lt; 6, I &lt;3 it', 'Fish & Chips, 5 < 6, I <3 it'],
    'tags an administrator typed' => ['<b>bold</b> and <a href="https://x.com">a link</a> and <em>stress</em> and <img src="x.png">', 'bold and a link and stress and'],
    'a quote entity' => ['He said &quot;hi&quot; and &#039;bye&#039;', 'He said “hi” and ‘bye’'], // texturized, as before
]);

test('a review is found as a duplicate of the same text', function () {
    createReview(['content' => 'Tom & Jerry said 5 < 6 "ok" it\'s']);
    $typed = glsr(GeminiLabs\SiteReviews\Modules\Sanitizer::class)->sanitizeTextPlain('Tom & Jerry said 5 < 6 "ok" it\'s');

    expect($typed)->toBe('Tom &amp; Jerry said 5 &lt; 6 "ok" it\'s')
        ->and(glsr_get_reviews(['content' => $typed, 'status' => 'all'])->total)->toBe(1);
});

/*
 * A row already in the database is text too, whoever wrote it: an earlier version, an import or
 * another plugin. It is printed everywhere the text of a review is printed as HTML.
 */

// a review with the value in each of its texts, written past the sanitizers
function reviewStoredAs(string $value): int
{
    global $wpdb;
    $words = str_repeat('word ', 60); // longer than an excerpt
    $review = createReview(['email' => 'stored@example.org', 'response' => 'A response.']);
    $wpdb->update($wpdb->posts, ['post_content' => "{$value} {$words}", 'post_title' => "{$value} title"], ['ID' => $review->ID]);
    $wpdb->update(glsr(Tables::class)->table('ratings'), ['name' => "{$value} name"], ['review_id' => $review->ID]);
    update_metadata('post', $review->ID, '_response', wp_slash("{$value} response"));
    update_metadata('post', $review->ID, '_custom_note', wp_slash("{$value} note"));
    clean_post_cache($review->ID);
    wp_cache_flush();
    return $review->ID;
}

// what a callback prints
function printed(callable $callback): string
{
    ob_start();
    $callback();
    return (string) ob_get_clean();
}

/**
 * The HTML of every page, screen, email and response that shows the review, by name.
 *
 * @return array<string, string>
 */
function printedEverywhere(int $reviewId): array
{
    require_once ABSPATH.'wp-admin/includes/meta-boxes.php';
    require_once ABSPATH.'wp-admin/includes/privacy-tools.php';
    require_once ABSPATH.'wp-admin/includes/revision.php';
    $html = [];
    $widget = fn (string $class, array $instance = []) => printed(fn () => (new $class())->widget([], $instance));
    $options = glsr(OptionManager::class);
    $options->set('settings.general.request_verification', 'yes');
    $options->set('settings.general.notifications', ['admin']);
    $tags = '{review_title} {review_content} {review_author} {review_response} {review_email} {review_ip} {review_link}';
    $options->set('settings.general.notification_message', $tags);
    $options->set('settings.general.request_verification_message', $tags);

    // the visitor
    wp_set_current_user(0);
    foreach (['yes', 'no'] as $excerpts) {
        $options->set('settings.reviews.excerpts', $excerpts);
        $html["reviews, excerpts {$excerpts}"] = do_shortcode('[site_reviews schema=true]');
        $html["review, excerpts {$excerpts}"] = do_shortcode('[site_review post_id="'.$reviewId.'"]');
    }
    $html['schema'] = printed(fn () => glsr(Schema::class)->render());
    glsr()->store('schemas', []);
    $html['reviews block'] = do_blocks('<!-- wp:site-reviews/reviews /-->');
    $html['review block'] = do_blocks('<!-- wp:site-reviews/review {"post_id":"'.$reviewId.'"} /-->');
    $html['reviews widget'] = $widget(SiteReviewsWidget::class);
    $html['review widget'] = $widget(SiteReviewWidget::class, ['post_id' => $reviewId]);
    $html['next page'] = implode('', array_filter(restRequest('GET', '/site-reviews/v1/render/reviews')->get_data(), 'is_string'));
    $html['modal'] = restRequest('GET', "/site-reviews/v1/render/reviews/{$reviewId}")->get_data()['review'];
    $html['page filters'] = apply_filters('the_content', '[site_review post_id="'.$reviewId.'"]');

    $row = get_post($reviewId);
    glsr()->sessionSet('form_invalid', true);
    glsr()->sessionSet('form_values', ['content' => $row->post_content, 'email' => $row->post_title, 'name' => $row->post_title, 'title' => $row->post_title]); // as they were typed
    $html['refused form'] = do_shortcode('[site_reviews_form]');
    glsr()->sessionClear();
    foreach ($html as $name => $output) {
        $html["{$name}, shortcodes run"] = do_shortcode($output); // as a block widget area does
    }

    // the emails
    $mails = count(sentMail());
    (new SendNotification(glsr_get_review($reviewId)))->handle();
    (new SendVerificationEmail(glsr_get_review($reviewId), 'https://example.org/verify'))->handle();
    $sent = array_slice(sentMail(), $mails);
    expect($sent)->toHaveCount(2);
    $html['notification'] = $sent[0]['message'];
    $html['verification'] = $sent[1]['message'];

    // the administrator
    wp_set_current_user(1);
    set_current_screen('edit-'.glsr()->post_type);
    $html['debug'] = do_shortcode('[site_review post_id="'.$reviewId.'" debug="true"]');
    foreach (['list', 'excerpt'] as $mode) {
        $GLOBALS['mode'] = $mode;
        $GLOBALS['post'] = get_post($reviewId);
        $html["list table, {$mode}"] = printed(fn () => (new ReviewsListTable(['screen' => 'edit-'.glsr()->post_type]))->single_row(get_post($reviewId)));
    }
    $toggle = new ToggleStatus(new Request(['post_id' => $reviewId, 'status' => 'publish']));
    $toggle->handle();
    $html['status link'] = $toggle->response()['link'];
    set_current_screen(glsr()->post_type);
    get_current_screen()->base = 'post';
    $post = get_post($reviewId, OBJECT, 'edit');
    $GLOBALS['post'] = $post;
    $html['title input'] = '<input name="post_title" value="'.esc_attr($post->post_title).'">';
    printed(fn () => wp_editor('', 'content')); // the first editor prints its stylesheet
    foreach (['__return_true', '__return_false'] as $rich) {
        add_filter('user_can_richedit', $rich);
        $edited = get_post($reviewId, OBJECT, 'edit');
        $html["editor, rich {$rich}"] = printed(fn () => wp_editor($edited->post_content, 'content'));
        remove_filter('user_can_richedit', $rich);
    }
    $GLOBALS['wp_meta_boxes'] = [];
    do_action('add_meta_boxes', glsr()->post_type, $post);
    do_action('add_meta_boxes_'.glsr()->post_type, $post);
    $html['metaboxes'] = printed(fn () => do_meta_boxes(get_current_screen(), 'normal', $post));
    $html['custom fields'] = printed(fn () => post_custom_meta_box($post));
    $revisionId = _wp_put_post_revision(get_post($reviewId));
    $html['revisions'] = implode('', array_column(wp_get_revision_ui_diff(get_post($reviewId), 0, $revisionId), 'diff'));
    $exporter = apply_filters('wp_privacy_personal_data_exporters', [])[glsr()->id]['callback'];
    $groups = $exporter('stored@example.org', 1)['data'];
    $html['export'] = wp_privacy_generate_personal_data_export_group_html(['group_label' => 'Reviews', 'items' => array_column($groups, 'data', 'item_id')]);
    glsr(Console::class)->clear();
    glsr_log()->error(get_post($reviewId)->post_title)->debug(glsr_get_review($reviewId)->toArray());
    $html['console'] = glsr(Template::class)->build('pages/tools/console', ['console_level' => 1, 'context' => ['console' => glsr(Console::class)->get(), 'id' => glsr()->id]]);

    set_current_screen('front');
    unset($GLOBALS['mode'], $GLOBALS['post'], $GLOBALS['wp_meta_boxes']);
    wp_set_current_user(0);
    return $html;
}

// the addresses in the HTML that a browser would run
function scriptAddresses(string $html): array
{
    $found = [];
    $tags = new WP_HTML_Tag_Processor($html);
    while ($tags->next_tag()) {
        foreach (['action', 'formaction', 'href', 'src', 'xlink:href'] as $name) {
            $value = preg_replace('/[\x00-\x20]+/', '', (string) $tags->get_attribute($name));
            if (preg_match('/^(?:javascript|vbscript|data:text)/i', $value)) {
                $found[] = $value;
            }
        }
    }
    return $found;
}

dataset('stored', [
    'a tag' => ['<img src=x onerror=alert(1)>'],
    'a tag a visitor typed as entities' => ['&lt;img src=x onerror=alert(1)&gt;'],
    'a tag typed as entities twice' => ['&amp;lt;img src=x onerror=alert(1)&amp;gt;'],
    'a tag typed as decimal references' => ['&#60;img src=x onerror=alert(1)&#62;'],
    'a tag typed as hexadecimal references' => ['&#x3c;img src=x onerror=alert(1)&#x3e;'],
    'a tag typed as references with no semicolon' => ['&ltimg src=x onerror=alert(1)&gt'],
    'a script' => ['<script>alert(1)</script>'],
    'a script typed as entities' => ['&lt;script&gt;alert(1)&lt;/script&gt;'],
    'the end of a textarea' => ['</textarea><img src=x onerror=alert(1)>'],
    'the end of a textarea typed as entities' => ['&lt;/textarea&gt;&lt;img src=x onerror=alert(1)&gt;'],
    'the end of a script typed as entities' => ['&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;'],
    'the end of an attribute' => ['"><img src=x onerror=alert(1)>'],
    'the end of an attribute typed as entities' => ['&quot;&gt;&lt;img src=x onerror=alert(1)&gt;'],
    'an attribute' => ['" onmouseover="alert(1)'],
    'an attribute typed as entities' => ['&quot; onmouseover=&quot;alert(1)'],
    'a tag split by a shortcode' => ['<[glsr_stored]img src=x onerror=alert(1)>'],
    'a shortcode that prints a tag' => ['[glsr_stored]'],
    'a shortcode typed as references' => ['&#91;glsr_stored&#93;'],
    'a block' => ['<!-- wp:html --><img src=x onerror=alert(1)><!-- /wp:html -->'],
    'a block typed as entities' => ['&lt;!-- wp:html --&gt;&lt;img src=x onerror=alert(1)&gt;&lt;!-- /wp:html --&gt;'],
    'a comment that is never closed' => ['<!-- <img src=x onerror=alert(1)>'],
    'braces' => ['{review_content} {{ content }}'],
]);

test('a stored review is printed as text everywhere', function (string $value) {
    add_shortcode('glsr_stored', fn () => '<img src=ran>');
    try {
        $plainId = reviewStoredAs('A plain value');
        $plain = printedEverywhere($plainId);
        wp_delete_post($plainId, true); // the review is the only one on the site
        $hostile = printedEverywhere(reviewStoredAs($value));
    } finally {
        remove_shortcode('glsr_stored');
    }

    $blank = array_keys(array_filter($plain, fn (string $html) => !str_contains($html, 'A plain value')));
    expect($blank)->toBe([]); // a place that shows no text proves nothing
    $differ = [];
    foreach ($plain as $name => $html) {
        $markup = array_diff_assoc(markupOf($hostile[$name]), markupOf($html)) + array_diff_assoc(markupOf($html), markupOf($hostile[$name]));
        if ($markup || scriptAddresses($hostile[$name])) {
            $differ[$name] = array_slice($markup, 0, 3);
        }
    }
    expect($differ)->toBe([]);
})->with('stored');

test('a stored tag that is never closed is printed nowhere', function () {
    $plainId = reviewStoredAs('A plain value');
    $plain = printedEverywhere($plainId);
    wp_delete_post($plainId, true); // the review is the only one on the site
    $hostile = printedEverywhere(reviewStoredAs('<img src=x onerror=alert(1) '));

    foreach ($plain as $name => $html) {
        expect(array_diff(markupOf($hostile[$name]), markupOf($html)))->toBe([], $name) // the text after the tag goes with it
            ->and(scriptAddresses($hostile[$name]))->toBe([], $name);
    }
});
