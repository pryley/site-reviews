<?php

use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Modules\Html\TemplateTags;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The {tag} vocabulary of the notification emails and verification messages.
 * NotificationTest proves the tags land in a real email; this is the tags that
 * no shipped notification template uses by default.
 */

beforeEach(fn () => resetPluginState());

test('the tag list renders as documentation for the settings screen', function () {
    $list = glsr(TemplateTags::class)->listTags(['include' => ['review_author', 'review_rating']]);

    expect($list)->toBe('<ul><li><code>{review_author}</code></li><li><code>{review_rating}</code></li></ul>');
});

test('a tag can be inserted into the vocabulary as well as filtered out', function () {
    $tags = glsr(TemplateTags::class)->filteredTags(['insert' => ['my_custom_tag' => 'What it does']]);

    expect($tags)->toHaveKey('my_custom_tag')
        ->and($tags['my_custom_tag'])->toBe('What it does');
});

test('the informational tags answer from the site and the review', function () {
    $review = createReview(['rating' => 3]);
    $tags = glsr(TemplateTags::class);

    expect($tags->tagAdminEmail())->toBe(get_bloginfo('admin_email'))
        ->and($tags->tagReviewResponse($review))->toBe('')
        ->and($tags->tagReviewStars($review))->toBe('★★★☆☆')
        ->and($tags->tagVerifyUrl($review))->toContain('glsr_='); // encrypted, never the plain id

    // @compat v6: review_link is an anchor to the edit screen
    expect($tags->tagReviewLink($review))->toStartWith('<a href=')
        ->and($tags->tagReviewLink($review))->toContain('post.php');
});

test('the site title, the response and the assigned links are escaped for the email they are printed in', function () {
    $blogname = fn () => 'Tom &amp; Jerry <b>Shop</b>'; // as WordPress stores a site title
    add_filter('pre_option_blogname', $blogname);
    $postId = createPost(['post_title' => 'A page']);
    $review = createReview(['assigned_posts' => $postId]);
    glsr(GeminiLabs\SiteReviews\Database\PostMeta::class)->set($review->ID, '_response', '<p class="x" style="color:red">Thanks <a href="javascript:x()">here</a></p><script>x()</script>'); // an 8.3.8 row, or a direct meta write
    $tags = glsr(TemplateTags::class);

    expect($tags->tagSiteTitle())->toBe('Tom &amp; Jerry &lt;b&gt;Shop&lt;/b&gt;')
        ->and($tags->tagReviewResponse(glsr(GeminiLabs\SiteReviews\Database\ReviewManager::class)->get($review->ID, true)))->toBe('Thanks <a href="x()">here</a>') // the key's output: the paragraph, the style and the script go, the scheme is cut as wp_kses_bad_protocol() cuts it
        ->and($tags->tagReviewAssignedLinks($review))->toBe('<a href="'.esc_url(get_the_permalink($postId)).'">A page</a>')
        ->and($tags->tagReviewAssignedLinks($review, '<%s|%s>'))->toBe('<'.get_the_permalink($postId).'|A page>'); // a chat format passes the address as text
    remove_filter('pre_option_blogname', $blogname);
});

test('the verified date is only a date for a review that was verified', function () {
    $review = createReview();
    $tags = glsr(TemplateTags::class);

    expect($tags->tagVerifiedDate($review))->toBe(''); // never verified

    glsr(PostMeta::class)->set($review->ID, '_verified_on', time());
    // a FRESH instance: the cached review above already memoized its (empty) meta
    $verified = new \GeminiLabs\SiteReviews\Review(get_post($review->ID));
    expect($tags->tagVerifiedDate($verified))->not->toBe('');
});

test('a tag of typed text has its quotes curled and is escaped, an address is escaped as typed, and markup stays markup', function () {
    $review = createReview([
        'content' => 'A 2x4 -- "nice"',
        'email' => 'ann--marie@example.org',
        'name' => 'O\'Brien',
        'title' => 'She said "great" & it\'s <b>5</b> > 4',
    ]);
    glsr(PostMeta::class)->set($review->ID, '_response', 'Thanks "again" <a href="https://x.test/2x4--a">here</a>');
    $tags = glsr(TemplateTags::class)->tags(glsr(GeminiLabs\SiteReviews\Database\ReviewManager::class)->get($review->ID, true));

    expect($tags['review_title'])->toBe('She said &#8220;great&#8221; &amp; it&#8217;s 5 &gt; 4')
        ->and($tags['review_content'])->toBe('A 2&#215;4 &#8212; &#8220;nice&#8221;')
        ->and($tags['review_author'])->toBe('O&#8217;Brien')
        ->and($tags['review_email'])->toBe('ann--marie@example.org') // wptexturize() would write the -- as a dash
        ->and($tags['edit_url'])->toEndWith('post.php?post='.$review->ID.'&amp;action=edit')
        ->and($tags['review_response'])->toBe('Thanks &#8220;again&#8221; <a href="https://x.test/2x4--a">here</a>')
        ->and($tags['review_link'])->toStartWith('<a href=');
});

test('a caller that writes the values itself asks for them as stored', function () {
    $review = createReview(['email' => 'ann@example.org', 'title' => 'She said "great" & it\'s 2x4']);
    $tags = glsr(TemplateTags::class)->tags($review, ['normalize' => false]);

    expect($tags['review_title'])->toBe('She said "great" &amp; it\'s 2x4') // the stored title
        ->and($tags['edit_url'])->toEndWith('post.php?post='.$review->ID.'&action=edit')
        ->and($tags['review_link'])->toStartWith('<a href=');
});

test('a snippet that fills a tag through the filter keeps its markup', function () {
    $filter = fn () => '<strong>Read "this"</strong>';
    add_filter('site-reviews/notification/tag/review_title', $filter);
    $tags = glsr(TemplateTags::class)->tags(createReview(['title' => 'A title']));
    remove_filter('site-reviews/notification/tag/review_title', $filter);

    expect($tags['review_title'])->toBe('<strong>Read "this"</strong>');
});

test('the filter of a tag receives every argument, cast and with its default', function () {
    $received = [];
    $filter = function ($value, $review, $args) use (&$received) {
        $received = $args;
        return $value;
    };
    add_filter('site-reviews/notification/tag/review_title', $filter, 10, 3);
    $tags = glsr(TemplateTags::class)->tags(createReview(['title' => 'It\'s here']), [
        'include' => ['review_title'],
        'normalize' => 'false',
        'unknown' => 'dropped',
    ]);
    remove_filter('site-reviews/notification/tag/review_title', $filter, 10);

    expect($received['include'])->toBe(['review_title'])
        ->and($received['normalize'])->toBeFalse()
        ->and(array_keys($received))->toBe(['exclude', 'html_tags', 'include', 'insert', 'normalize', 'text_tags'])
        ->and($tags)->toBe(['review_title' => 'It\'s here']);
});

test('a caller names the tags that hold markup and the tags that hold typed text', function () {
    $review = createReview(['title' => 'It\'s here']);
    $args = ['include' => ['review_title']];
    $tags = glsr(TemplateTags::class);

    expect($tags->tags($review, $args)['review_title'])->toBe('It&#8217;s here') // curled
        ->and($tags->tags($review, $args + ['text_tags' => []])['review_title'])->toBe('It&#039;s here') // escaped as typed
        ->and($tags->tags($review, $args + ['html_tags' => ['review_title'], 'text_tags' => []])['review_title'])->toBe('It\'s here'); // as stored
});

test('a passed list of tags replaces the default list', function () {
    $args = glsr(GeminiLabs\SiteReviews\Defaults\TemplateTagsArgsDefaults::class)->restrict([
        'html_tags' => ['review_title'],
        'text_tags' => [],
    ]);

    expect($args['html_tags'])->toBe(['review_title'])
        ->and($args['text_tags'])->toBe([]);
});

test('a title with a quote stays inside a link\'s title and a mailto subject of an owner\'s message', function () {
    $review = createReview(['email' => 'ann@example.org', 'title' => 'x" onmouseover="alert(1)']);
    $email = glsr(GeminiLabs\SiteReviews\Modules\Email::class)->compose([
        'message' => '<a href="mailto:{review_email}?subject=Re: {review_title}" title="{review_title}">{review_title}</a>',
        'subject' => 'A subject',
        'template-tags' => glsr(TemplateTags::class)->tags($review),
        'to' => 'a@example.org',
    ]);
    $processor = new WP_HTML_Tag_Processor($email->read());
    $anchor = [];
    while ($processor->next_tag('a')) {
        if (null !== $processor->get_attribute('title')) {
            $anchor = ['href' => $processor->get_attribute('href'), 'names' => $processor->get_attribute_names_with_prefix(''), 'title' => $processor->get_attribute('title')];
        }
    }

    expect($anchor['names'] ?? [])->toBe(['href', 'title'])
        ->and($anchor['title'])->toBe('x” onmouseover=”alert(1)') // the whole title
        ->and($anchor['href'])->toBe('mailto:ann@example.org?subject=Re: x” onmouseover=”alert(1)')
        ->and($email->read())->toContain('>x&#8221; onmouseover=&#8221;alert(1)</a>');
});
