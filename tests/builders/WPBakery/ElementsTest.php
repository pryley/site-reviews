<?php

use GeminiLabs\SiteReviews\Integrations\WPBakery\Hooks;
use GeminiLabs\SiteReviews\Integrations\WPBakery\Shortcodes\VcSiteReview;
use GeminiLabs\SiteReviews\Integrations\WPBakery\Shortcodes\VcSiteReviews;
use GeminiLabs\SiteReviews\Integrations\WPBakery\Shortcodes\VcSiteReviewsForm;
use GeminiLabs\SiteReviews\Integrations\WPBakery\Shortcodes\VcSiteReviewsSummary;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The four elements in a real WPBakery: mapped, given their fields and read back by WPBakery's
 * own functions. The stub's vc_map() keeps nothing, so in the main suite no element is mapped.
 */

beforeEach(function () {
    resetPluginState();
});

/**
 * The parameters WPBakery mapped for an element, by name.
 */
function wpbakeryParams(string $tag): array
{
    return array_column(\WPBMap::getShortCode($tag)['params'], null, 'param_name');
}

/**
 * The field WPBakery renders for a parameter in the settings of an element.
 */
function wpbakeryField(string $tag, string $name, string $value = ''): string
{
    $param = wpbakeryParams($tag)[$name];
    (new \Vc_Edit_Form_Fields($tag, []))->loadDefaultParams();
    return (string) \WpbakeryShortcodeParams::renderSettingsField($param['type'], $param, $value, $tag);
}

dataset('elements', [
    'site_review' => ['site_review', VcSiteReview::class, 'wpbakery-site-review'],
    'site_reviews' => ['site_reviews', VcSiteReviews::class, 'wpbakery-site-reviews'],
    'site_reviews_form' => ['site_reviews_form', VcSiteReviewsForm::class, 'wpbakery-site-reviews-form'],
    'site_reviews_summary' => ['site_reviews_summary', VcSiteReviewsSummary::class, 'wpbakery-site-reviews-summary'],
]);

test('the integration reads the version of WPBakery', function () {
    $hooks = glsr(Hooks::class);

    expect(protectedMethod(Hooks::class, 'isInstalled')->invoke($hooks))->toBeTrue()
        ->and(protectedMethod(Hooks::class, 'version')->invoke($hooks))->toBe(WPB_VC_VERSION)
        ->and(protectedMethod(Hooks::class, 'isVersionSupported')->invoke($hooks))->toBeTrue();
});

test('wpbakery maps the element as the class of the plugin', function (string $tag, string $className) {
    $element = \WPBMap::getShortCode($tag);

    expect($element['php_class_name'])->toBe($className)
        ->and($element['category'])->toBe('Site Reviews')
        ->and($element['name'])->not->toBe('')
        ->and(wpbakery()->getShortCode($tag)->shortcodeClass())->toBeInstanceOf($className);
})->with('elements');

test('wpbakery renders a field for each parameter of the element', function (string $tag) {
    foreach (wpbakeryParams($tag) as $name => $param) {
        expect(wpbakeryField($tag, $name))->toContain("name=\"{$name}\"");
    }
})->with('elements');

test('wpbakery adds the wpbakery source to the attributes of the element', function (string $tag) {
    expect(vc_map_get_attributes($tag)['from'])->toBe('wpbakery');
})->with('elements');

test('the display option is a range field with the limits of the option', function () {
    $field = wpbakeryField('site_reviews', 'display', '7');

    expect($field)->toContain('type="range"')
        ->and($field)->toContain('type="number"')
        ->and($field)->toContain('value="7"')
        ->and($field)->toContain('min="1"');
});

test('the element renders inside its wrapper', function (string $tag, string $className, string $wrapper) {
    createReview(['rating' => 5, 'title' => 'A real WPBakery']);

    $html = do_shortcode("[{$tag} from=\"wpbakery\"]");

    expect($html)->toStartWith("<div class=\"{$wrapper}\">")
        ->and($html)->toContain('data-from="wpbakery"');
})->with('elements');

test('the style options of the summary element set the classes and variables of its wrapper', function () {
    $html = do_shortcode('[site_reviews_summary from="wpbakery" style_align="center" style_bar_color="#00ff00" style_max_width="30ch" style_rating_color="#ff0000"]');

    preg_match('/^<div class="([^"]*)" style="([^"]*)">/', $html, $matches);
    expect(explode(' ', $matches[1]))->toContain('wpbakery-site-reviews-summary', 'items-justified-center', 'has-bar-color', 'has-rating-color')
        ->and($matches[2])->toBe('--glsr-bar-bg:#00ff00;--glsr-max-w:30ch;--glsr-summary-star-bg:#ff0000;');
});

test('the search of the review element finds a review by its title', function () {
    $review = createReview(['rating' => 5, 'title' => 'Searchable']);
    createReview(['rating' => 5, 'title' => 'Something else']);

    $results = apply_filters('vc_autocomplete_site_review_post_id_callback', 'Searchable', 'site_review', 'post_id');

    expect($results)->toBe([
        ['label' => "ID: {$review->ID} - Searchable", 'value' => $review->ID],
    ]);
});

test('wpbakery shows the title of a saved post in the assigned posts field', function () {
    $postId = createPost(['post_title' => 'A saved page']);

    $field = wpbakeryField('site_reviews', 'assigned_posts', (string) $postId);

    expect($field)->toContain("<option value=\"{$postId}\" selected=\"selected\">")
        ->and($field)->toContain("ID: {$postId} - A saved page");
});
