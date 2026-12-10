<?php

use GeminiLabs\SiteReviews\Modules\Schema;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createTerm;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The JSON-LD schema. A shortcode with schema=true stores its schema
 * (SiteReviewsShortcode), and PublicController::renderSchema prints whatever was
 * stored on wp_footer — but only when no SEO plugin has been nominated to own
 * the schema (the schema.integration.plugin setting).
 */

beforeEach(function () {
    resetPluginState();
    // Stored schemas live on the Application's storage, a process-wide singleton — they would
    // otherwise leak from one test into the next.
    glsr()->discard('schemas');
    // Core hooks the_block_template_skip_link on wp_footer as a back-compat sentinel
    // (get_the_block_template_html() checks has_action() to detect the skip link being unhooked).
    // The function is deprecated since 6.4, so firing wp_footer — which is how the plugin's schema
    // hook is proven — trips the deprecation. Core's business, not the plugin's, so unhook it here.
    remove_action('wp_footer', 'the_block_template_skip_link');
});

function renderFooter(): string
{
    ob_start();
    do_action('wp_footer');
    return (string) ob_get_clean();
}

test('prints no schema when no shortcode asked for one', function () {
    createReview();
    do_shortcode('[site_reviews]');
    expect(renderFooter())->not->toContain('application/ld+json');
});

test('prints the schema of a reviews shortcode', function () {
    createReview(['rating' => 5]);
    createReview(['rating' => 3]);
    do_shortcode('[site_reviews schema=true]');
    $footer = renderFooter();
    expect($footer)->toContain('application/ld+json')
        ->toContain('class="site-reviews-schema"')
        ->toContain('aggregateRating');
});

test('the schema sends the review and the settings as plain text decoded once, and the print escapes the brackets', function () {
    $setting = fn () => ['default' => 'custom', 'custom' => 'A &amp; B &lt;3']; // as a stored row of an earlier version reads
    add_filter('site-reviews/option/schema/name', $setting);
    createReview(['content' => 'Love "it" <3 & more', 'name' => "O'Neil & Co", 'rating' => 5, 'title' => 'Tom & Jerry <3']);
    do_shortcode('[site_reviews schema=true]');
    $footer = renderFooter();
    remove_filter('site-reviews/option/schema/name', $setting);
    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $footer, $match);
    $schema = json_decode($match[1] ?? '', true);
    $review = $schema['review'][0] ?? $schema[0]['review'][0] ?? [];

    expect($review['name'] ?? null)->toBe('Tom & Jerry <3')
        ->and($review['reviewBody'] ?? null)->toBe('Love "it" <3 & more')
        ->and($review['author']['name'] ?? null)->toBe("O'Neil & Co")
        ->and($schema['name'] ?? $schema[0]['name'] ?? null)->toBe('A & B <3') // the reviewed thing's name, from the setting
        ->and($match[1])->not->toContain('<')->not->toContain('&amp;'); // the print's JSON_HEX_TAG and JSON_HEX_AMP
});

test('prints the schema of a summary shortcode', function () {
    createReview(['rating' => 5]);
    do_shortcode('[site_reviews_summary schema=true]');
    expect(renderFooter())->toContain('application/ld+json');
});

test('stores and retrieves a schema', function () {
    expect(glsr(Schema::class)->exists())->toBeFalse();
    glsr(Schema::class)->store(['@type' => 'Thing']);
    expect(glsr(Schema::class)->exists())->toBeTrue();
    expect(glsr(Schema::class)->retrieve())->toContain(['@type' => 'Thing']);
});

/*
 * Where the summary's name/description/url come from: the current page, unless a
 * per-page custom field or a plugin setting overrides it. The tests stand on a
 * hand-built query (resetRequestState() puts the globals back afterwards).
 */

function onSingularPage(int $postId): void
{
    global $post, $wp_query;
    $post = get_post($postId);
    $wp_query->queried_object = $post;
    $wp_query->queried_object_id = $postId;
    $wp_query->is_singular = true;
    setup_postdata($post);
}

function onArchivePage(callable $setup): void
{
    global $wp_query;
    $wp_query->is_archive = true;
    $setup($wp_query);
}

/**
 * A summary schema built from two 5-star ratings, so the emptiness gate passes.
 */
function builtSummary(): array
{
    return glsr(Schema::class)->buildSummary(['from' => 'test'], [5 => 2]);
}

test('the summary describes the current page', function () {
    onSingularPage(createPost([
        'post_excerpt' => 'A page about things.',
        'post_title' => 'The Reviewed Page',
    ]));

    $schema = builtSummary();

    expect($schema['@type'])->toBe('LocalBusiness') // the default type
        ->and($schema['name'])->toBe('The Reviewed Page')
        ->and($schema['description'])->toBe('A page about things.')
        ->and($schema['url'])->toBe(get_permalink());
    expect($schema['aggregateRating']['ratingValue'])->toEqual(5)
        ->and($schema['aggregateRating']['reviewCount'])->toEqual(2)
        ->and($schema['aggregateRating']['bestRating'])->toEqual(5);
});

test('a page with no excerpt is described by its trimmed content', function () {
    onSingularPage(createPost([
        'post_content' => 'The content stands in for the missing excerpt.',
        'post_excerpt' => '',
    ]));

    expect(builtSummary()['description'])->toBe('The content stands in for the missing excerpt.');
});

test('a custom field on the page beats the setting', function () {
    // The documented per-page override: a `schema_name` custom field.
    $postId = createPost(['post_title' => 'The page title']);
    update_post_meta($postId, 'schema_name', 'What the owner called it');
    onSingularPage($postId);

    expect(builtSummary()['name'])->toBe('What the owner called it');
});

test('a Product summary carries its offer and an @id', function () {
    // Google requires Product reviews to have an offer or an @id; the plugin builds the offer
    // from the price fields and derives an @id from the url when none was set.
    $postId = createPost(['post_title' => 'A Product Page']);
    update_post_meta($postId, 'schema_price', '99.00');
    update_post_meta($postId, 'schema_pricecurrency', 'EUR');
    onSingularPage($postId);
    glsr(\GeminiLabs\SiteReviews\Database\OptionManager::class)
        ->set('settings.schema.type.default', 'Product');

    $schema = builtSummary();

    expect($schema['@type'])->toBe('Product')
        ->and($schema['@id'])->toBe(get_permalink().'#product')
        ->and($schema['offers']['@type'])->toBe('AggregateOffer')
        ->and($schema['offers']['price'])->toBe('99.00')
        ->and($schema['offers']['priceCurrency'])->toBe('EUR');
});

test('an archive summary is named and addressed by its archive', function () {
    $termId = createTerm(['taxonomy' => 'category', 'name' => 'Reviewed Category']);
    onArchivePage(function ($wp_query) use ($termId) {
        $wp_query->is_category = true;
        $wp_query->queried_object = get_term($termId);
        $wp_query->queried_object_id = $termId;
    });

    $schema = builtSummary();

    expect($schema['name'])->toContain('Reviewed Category')
        ->and($schema['url'])->toBe(get_category_link($termId))
        ->and($schema['description'])->not->toBeEmpty(); // the term description
});

/*
 * The remaining archive flavours each resolve their own url. One test per flavour: the
 * query flags live on the wp_query global, which only the between-test teardown resets.
 */

test('a tag archive is addressed by its tag link', function () {
    $tagId = createTerm(['taxonomy' => 'post_tag']);
    onArchivePage(function ($wp_query) use ($tagId) {
        $wp_query->is_tag = true;
        $wp_query->queried_object = get_term($tagId);
    });

    expect(builtSummary()['url'])->toBe(get_tag_link($tagId));
});

test('an author archive is addressed by the author page', function () {
    $userId = createUser();
    onArchivePage(function ($wp_query) use ($userId) {
        $wp_query->is_author = true;
        $wp_query->queried_object = get_user_by('id', $userId);
    });

    expect(builtSummary()['url'])->toBe(get_author_posts_url($userId));
});

test('a post type archive is addressed by its archive link', function () {
    onArchivePage(function ($wp_query) {
        $wp_query->is_post_type_archive = true;
        $wp_query->queried_object = get_post_type_object('post');
        $wp_query->set('post_type', 'post'); // post_type_archive_title() reads the query var
    });

    expect(builtSummary()['url'])->toBe(get_post_type_archive_link('post'));
});

test('a taxonomy archive is addressed by its term link', function () {
    $termId = createTerm(['taxonomy' => glsr()->taxonomy]);
    onArchivePage(function ($wp_query) use ($termId) {
        $wp_query->is_tax = true;
        $wp_query->queried_object = get_term($termId);
    });

    expect(builtSummary()['url'])->toBe(get_term_link($termId));
});

test('a page with no ratings gets no summary schema at all', function () {
    // An empty aggregateRating is a Google penalty, not a schema.
    expect(glsr(Schema::class)->buildSummary(['assigned_posts' => 999999001], []))->toBe([]);
});

test('generate stores what the parser produced, and hands it back', function () {
    // Priority 1: the SEO integrations (Elementor et al) hang on this filter too, and they
    // stand down when an earlier callback has already produced a schema.
    add_filter('site-reviews/schema/generate', fn () => ['@type' => 'Generated'], 1);

    expect(glsr(Schema::class)->generate())->toBe(['@type' => 'Generated']);
    expect(glsr(Schema::class)->retrieve())->toContain(['@type' => 'Generated']);
});

test('leaves the schema to the seo plugin that owns it', function () {
    // renderSchema() stands down when an SEO integration is nominated.
    glsr(\GeminiLabs\SiteReviews\Database\OptionManager::class)
        ->set('settings.schema.integration.plugin', 'yoast');
    createReview();
    do_shortcode('[site_reviews schema=true]');
    expect(renderFooter())->not->toContain('application/ld+json');
});

/*
 * The parser half: reading the schema request out of the page's own content —
 * blocks and classic shortcodes — rather than out of a rendered shortcode.
 */

function pageWithContent(string $content): void
{
    $GLOBALS['post'] = get_post(createPost(['post_content' => $content]));
    // The SEO integrations (Elementor et al) hang on schema/generate and, woken
    // by the suite's stubs, would consume a third party's return values — the one
    // thing a stubbed integration may not do. These tests are about the CONTENT
    // parser, which only runs when no integration answered; hooks are restored
    // per test (restoreHooks), so detaching them here leaks nowhere.
    remove_all_filters('site-reviews/schema/generate');
}

test('a reviews block asking for schema gets one from the page content', function () {
    createReview(['rating' => 4]);
    pageWithContent('<!-- wp:site-reviews/reviews {"schema":true} /-->');

    $schema = glsr(\GeminiLabs\SiteReviews\Modules\SchemaParser::class)->generate();

    expect($schema)->not->toBeEmpty()
        ->and($schema['@type'] ?? '')->not->toBe('');
});

test('a summary block is found even when it is nested inside another block', function () {
    createReview(['rating' => 5]);
    pageWithContent(
        '<!-- wp:group --><!-- wp:site-reviews/summary {"schema":true} /--><!-- /wp:group -->'
    );

    $schema = glsr(\GeminiLabs\SiteReviews\Modules\SchemaParser::class)->generate();

    expect($schema)->not->toBeEmpty();
});

test('a classic summary shortcode in the content gets a schema too', function () {
    createReview(['rating' => 5]);
    pageWithContent('[site_reviews_summary schema=true]');

    $schema = glsr(\GeminiLabs\SiteReviews\Modules\SchemaParser::class)->generate();

    expect($schema)->not->toBeEmpty();
});

test('content that asks for nothing gets nothing', function () {
    // A review exists, so a block or shortcode that ignored its schema flag would build one.
    createReview(['rating' => 4]);
    $parser = glsr(\GeminiLabs\SiteReviews\Modules\SchemaParser::class);

    pageWithContent('Just some prose without a single bracket.');
    expect($parser->generate())->toBe([]);

    pageWithContent('<!-- wp:site-reviews/reviews /--><!-- wp:site-reviews/summary /-->');
    expect($parser->generate())->toBe([]);

    pageWithContent('[site_reviews][site_reviews_summary]');
    expect($parser->generate())->toBe([]);
});

test('the schema holds the text of a review as it is stored', function () {
    createReview(['content' => 'Fish & Chips > all, 5 < 6, I <3 it', 'rating' => 5, 'title' => 'Fish & Chips > all, 5 < 6, I <3 it']);
    do_shortcode('[site_reviews schema=true]');
    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', renderFooter(), $matches);
    $schema = json_decode($matches[1] ?? '', true);
    $review = $schema['review'][0] ?? $schema[0]['review'][0] ?? [];
    expect($review['name'] ?? null)->toBe('Fish & Chips > all, 5 < 6, I <3 it') // a JSON string is text, decoded once
        ->and($review['reviewBody'] ?? null)->toBe('Fish & Chips > all, 5 < 6, I <3 it');
});

test('a hostile review reaches the schema with no tag', function () {
    createReview(['content' => '<img src=x onerror=alert(1)>x &lt;b&gt; <a href="javascript:alert(1)">l</a> <script>alert(2)</script> & <3', 'rating' => 1, 'title' => '<img src=x onerror=alert(1)>x &lt;b&gt; <a href="javascript:alert(1)">l</a> <script>alert(2)</script> & <3']);
    do_shortcode('[site_reviews schema=true]');
    preg_match('#<script type="application/ld\\+json"[^>]*>(.*?)</script>#s', renderFooter(), $matches);
    $json = $matches[1] ?? '';
    $review = json_decode($json, true)['review'][0] ?? json_decode($json, true)[0]['review'][0] ?? [];

    expect($json)->not->toContain('<') // JSON_HEX_TAG: no bracket reaches the script block
        ->and($review['reviewBody'] ?? '')->not->toMatch('/<[a-z\/!]/i') // no tag, the typed <3 is text
        ->and($review['reviewBody'] ?? '')->toContain('x b> l & <3'); // the script goes with its words, and so does the bracket of a tag typed as entities
});

test('a tag typed as entities starts no tag in the schema, however an SEO plugin prints it', function (string $typed) {
    createReview(['content' => $typed, 'name' => $typed, 'rating' => 1, 'title' => $typed]);
    do_shortcode('[site_reviews schema=true]');
    $review = glsr(Schema::class)->retrieve()[0]['review'][0] ?? [];
    $printed = (string) wp_json_encode($review, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); // as Yoast SEO 25.8 prints its graph

    expect($review)->toHaveKeys(['author', 'name', 'reviewBody'])
        ->and($printed)->not->toMatch('~<[a-zA-Z/!?]~');
})->with([
    'a script closer' => ['&lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt;'],
    'a script closer in numeric references' => ['&#60;/script&#62;&#x3c;script&#x3e;alert(1)'],
    'a comment' => ['&lt;!--&lt;script&gt; x'],
    'halves two dropped tags leave' => ['<<b>/script><<b>script>alert(1)'],
]);

