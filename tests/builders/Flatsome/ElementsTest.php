<?php

use GeminiLabs\SiteReviews\Integrations\Flatsome\Hooks;
use GeminiLabs\SiteReviews\Tests\InteractsWithAjax;
use UxBuilder\Elements\ElementOptions;
use UxBuilder\Options\Options;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

uses(InteractsWithAjax::class);

/*
 * The four elements in the UX Builder of a real Flatsome: registered, given their options and
 * saved as shortcodes by the builder's own classes. The stub's add_ux_builder_shortcode() keeps
 * nothing, so in the main suite no element is registered.
 */

beforeEach(function () {
    resetPluginState();
});

/**
 * The options of an element as the UX Builder reads them, by name.
 */
function flatsomeOptions(string $tag): array
{
    return (new ElementOptions(ux_builder_shortcodes()->get($tag)['options']))->flatten()->get_options();
}

/**
 * The shortcode the UX Builder saves for an element.
 */
function flatsomeShortcode(string $tag, array $values = []): string
{
    $options = (new ElementOptions(ux_builder_shortcodes()->get($tag)['options']))
        ->set_values($values)
        ->camelcase()
        ->get_values();
    $options = json_decode(wp_json_encode($options), true); // the editor sends JSON
    return trim(ux_builder('to-string')->transform([compact('tag', 'options')]));
}

dataset('elements', [
    'site_review' => ['site_review', 'icon-review.svg'],
    'site_reviews' => ['site_reviews', 'icon-reviews.svg'],
    'site_reviews_form' => ['site_reviews_form', 'icon-form.svg'],
    'site_reviews_summary' => ['site_reviews_summary', 'icon-summary.svg'],
]);

test('the integration reads the version of Flatsome from its theme', function () {
    $hooks = glsr(Hooks::class);

    expect(protectedMethod(Hooks::class, 'isInstalled')->invoke($hooks))->toBeTrue()
        ->and(protectedMethod(Hooks::class, 'version')->invoke($hooks))->toBe(UX_BUILDER_VERSION)
        ->and(protectedMethod(Hooks::class, 'isVersionSupported')->invoke($hooks))->toBeTrue();
});

test('flatsome registers the element in the category of the plugin', function (string $tag, string $icon) {
    $element = ux_builder_shortcodes()->get($tag);

    expect($element['tag'])->toBe($tag)
        ->and($element['category'])->toBe('Site Reviews')
        ->and($element['thumbnail'])->toEndWith("/flatsome/{$icon}")
        ->and($element['wrap'])->toBeFalse();
})->with('elements');

test('flatsome has an option type for each option of the element', function (string $tag) {
    $types = (new \ReflectionProperty(Options::class, 'types'))->getValue();
    $options = flatsomeOptions($tag);

    expect($options)->toHaveKeys(['class', 'from', 'hide', 'id']);
    foreach ($options as $name => $option) {
        expect($types)->toHaveKey($option->get_data('type'), message: $name);
    }
})->with('elements');

test('flatsome turns the element into the data of its editor', function (string $tag) {
    $element = ux_builder_shortcodes()->to_array()[$tag];

    expect(array_column($element['options'], 'type'))->each->toBe('group')
        ->and($element['presets'][0]['content']['tag'])->toBe($tag)
        ->and($element['presets'][0]['content']['options']['from'])->toBe('flatsome');
})->with('elements');

test('flatsome saves the options that were changed and where the shortcode comes from', function () {
    expect(flatsomeShortcode('site_reviews'))->toBe('[site_reviews from="flatsome"]')
        ->and(flatsomeShortcode('site_reviews', ['display' => '3', 'style_rating_color' => 'rgb(255,0,0)']))
        ->toBe('[site_reviews from="flatsome" display="3" style_rating_color="rgb(255,0,0)"]');
});

test('the saved shortcode renders the reviews', function (string $tag) {
    createReview(['rating' => 5, 'title' => 'A real Flatsome']);

    expect(do_shortcode(flatsomeShortcode($tag)))->toContain("data-from=\"flatsome\"")
        ->toContain("data-shortcode=\"{$tag}\"");
})->with('elements');

test('the colour options set the classes and variables of the summary', function () {
    createReview(['rating' => 5]);

    $html = do_shortcode(flatsomeShortcode('site_reviews_summary', [
        'style_bar_color' => 'rgba(0,0,255,0.5)',
        'style_max_width' => '60ch',
        'style_rating_color' => 'rgb(255,0,0)',
    ]));

    expect($html)->toContain('has-bar-color has-rating-color')
        ->and($html)->toContain('--glsr-max-w:60ch;')
        ->and($html)->toContain('--glsr-summary-star-bg:rgb(255,0,0);')
        ->and($html)->toContain('--glsr-bar-bg:rgba(0,0,255,0.5);');
});

test('the search of a post option answers with the posts of the plugin', function () {
    wp_set_current_user(createUser(['role' => 'editor']));
    $postId = createPost(['post_title' => 'Searchable']);
    createPost(['post_title' => 'Other']);
    $this->setUpAjax();
    $_GET = [
        'id' => (string) $postId,
        'option' => flatsomeOptions('site_reviews')['assigned_posts']->get_data('config')['postSelect'],
        'query' => 'Searchable',
        'security' => wp_create_nonce("ux-builder-{$postId}"),
    ];
    $_REQUEST = $_GET;

    $found = $this->jsonSentBy(fn () => do_action('wp_ajax_ux_builder_search_posts'));
    $_GET['values'] = [(string) $postId];
    $selected = $this->jsonSentBy(fn () => do_action('wp_ajax_ux_builder_get_posts'));
    $this->tearDownAjax();

    expect($found['success'])->toBeTrue()
        ->and(array_column($found['data'], 'title', 'id'))->toHaveKey($postId, 'Searchable')
        ->and(array_column($found['data'], 'title'))->not->toContain('Other')
        ->and($selected['data'])->toBe([['id' => $postId, 'title' => 'Searchable']]);
});
