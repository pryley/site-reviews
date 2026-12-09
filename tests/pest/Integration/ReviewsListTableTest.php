<?php

use GeminiLabs\SiteReviews\Controllers\ReviewController;

use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The excerpt WordPress shows for a review in the list table's excerpt view, and anywhere else
 * get_the_excerpt() is read for a review: WordPress's own steps with the costly ones bounded. The
 * posts here are WP_Post objects that never touch the database, since a review stored before 9.0
 * may hold any content and the save layer encodes a comment typed today.
 */

beforeEach(fn () => resetPluginState());

function reviewPost(string $content, int $id = 0): WP_Post
{
    return new WP_Post((object) [
        'ID' => $id,
        'comment_status' => 'closed',
        'filter' => 'raw',
        'post_content' => $content,
        'post_date' => '2026-01-01 00:00:00',
        'post_excerpt' => '',
        'post_name' => "review-{$id}",
        'post_status' => 'publish',
        'post_title' => '',
        'post_type' => glsr()->post_type,
    ]);
}

/**
 * The excerpt WordPress builds without the plugin's filter.
 */
function wordpressExcerpt(WP_Post $post): string
{
    remove_filter('get_the_excerpt', [glsr(ReviewController::class), 'filterReviewExcerpt'], 9);
    try {
        return get_the_excerpt($post);
    } finally {
        add_filter('get_the_excerpt', [glsr(ReviewController::class), 'filterReviewExcerpt'], 9, 2);
    }
}

test('the excerpt is never handed to wp_trim_excerpt\'s own steps: no shortcode is stripped or run and no embed is fetched', function () {
    $stripped = 0;
    $counter = function (array $names) use (&$stripped) {
        ++$stripped;
        return $names;
    };
    add_filter('strip_shortcodes_tagnames', $counter);
    $requests = 0;
    $blocked = function () use (&$requests) {
        ++$requests;
        return new WP_Error('blocked', 'test');
    };
    add_filter('pre_http_request', $blocked, 1);
    add_shortcode('glsrtestran', fn () => 'SHORTCODE-RAN');
    $urls = implode("\n", array_fill(0, 64, 'https://example.org/video/1'));
    $post = reviewPost("words [gallery] [embed]https://example.org/x[/embed] [glsrtestran]\n<!-- wp:paragraph -->\n<!-- wp:paragraph -->\n{$urls}");
    $excerpt = get_the_excerpt($post);
    remove_shortcode('glsrtestran');
    remove_filter('pre_http_request', $blocked, 1);
    remove_filter('strip_shortcodes_tagnames', $counter);

    expect($stripped)->toBe(0)
        ->and($requests)->toBe(0)
        ->and($excerpt)->not->toContain('SHORTCODE-RAN')
        ->toContain('words')
        ->not->toContain('<!--');
});

test('on content WordPress reads in one pass the excerpt equals WordPress\'s own', function () {
    $contents = [
        'balanced blocks' => "<!-- wp:paragraph -->\n<p>First paragraph of the review.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Second one.</p>\n<!-- /wp:paragraph -->",
        'image between paragraphs' => "<!-- wp:paragraph --><p>Before.</p><!-- /wp:paragraph --><!-- wp:image {\"id\":1} --><figure class=\"wp-block-image\"><img src=\"https://example.org/a.png\" alt=\"\"/></figure><!-- /wp:image --><!-- wp:paragraph --><p>After.</p><!-- /wp:paragraph -->",
        'plain comments' => "Hello <!-- a note --> there <!--[if mso]>x<![endif]--> friend.",
        'one open block' => "<!-- wp:paragraph -->\n<p>Never closed.</p>",
        'one unended brace' => '<!-- wp:paragraph {"x":"never ends --> words after',
        'custom html with a delimiter' => "<!-- wp:html -->\n<div><!-- wp:paragraph --> literal</div>\n<!-- /wp:html -->",
        'plain text' => "Just a review.\n\nWith two paragraphs and \"quotes\" -- dashes...",
        'long text' => str_repeat('Many words here. ', 100),
    ];
    foreach ($contents as $name => $content) {
        $post = reviewPost($content);
        expect(get_the_excerpt($post))->toBe(wordpressExcerpt($post), $name);
    }
});

test('a post of another type keeps WordPress\'s excerpt untouched', function () {
    $post = reviewPost('[gallery] A page with a shortcode and <!-- wp:paragraph --> an opener.');
    $post->post_type = 'page';
    expect(get_the_excerpt($post))->toBe(wordpressExcerpt($post));
});
