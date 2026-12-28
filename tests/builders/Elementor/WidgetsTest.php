<?php

use Elementor\Plugin;
use GeminiLabs\SiteReviews\Integrations\Elementor\Controls\MultiSwitcher;
use GeminiLabs\SiteReviews\Integrations\Elementor\Controls\Select2Ajax;
use GeminiLabs\SiteReviews\Integrations\Elementor\Hooks;
use GeminiLabs\SiteReviews\Integrations\Elementor\Widgets\ElementorSiteReview;
use GeminiLabs\SiteReviews\Integrations\Elementor\Widgets\ElementorSiteReviews;
use GeminiLabs\SiteReviews\Integrations\Elementor\Widgets\ElementorSiteReviewsForm;
use GeminiLabs\SiteReviews\Integrations\Elementor\Widgets\ElementorSiteReviewsSummary;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The four widgets in a real Elementor: registered, given their controls and rendered by
 * Elementor's own classes. The main suite's instance has Elementor active too, but nothing there
 * renders a widget.
 */

beforeEach(function () {
    resetPluginState();
    // the answer of Elementor's API, which it reads when the widgets are registered
    add_filter('pre_transient_elementor_remote_info_api_data_'.ELEMENTOR_VERSION, fn () => ['pro_widgets' => []]);
});

function elementorElement(string $name, array $settings = []): array
{
    return [
        'elType' => 'widget',
        'elements' => [],
        'id' => 'glsrxx1',
        'settings' => $settings,
        'widgetType' => $name,
    ];
}

function elementorRender(string $name, array $settings = []): string
{
    ob_start();
    Plugin::$instance->elements_manager->create_element_instance(elementorElement($name, $settings))->print_element();
    return trim((string) ob_get_clean());
}

dataset('widgets', [
    'site_review' => ['site_review', ElementorSiteReview::class, 'elementor-site-review'],
    'site_reviews' => ['site_reviews', ElementorSiteReviews::class, 'elementor-site-reviews'],
    'site_reviews_form' => ['site_reviews_form', ElementorSiteReviewsForm::class, 'elementor-site-reviews-form'],
    'site_reviews_summary' => ['site_reviews_summary', ElementorSiteReviewsSummary::class, 'elementor-site-reviews-summary'],
]);

test('the integration reads the version of Elementor', function () {
    $hooks = glsr(Hooks::class);

    expect(protectedMethod(Hooks::class, 'isInstalled')->invoke($hooks))->toBeTrue()
        ->and(protectedMethod(Hooks::class, 'version')->invoke($hooks))->toBe(ELEMENTOR_VERSION)
        ->and(protectedMethod(Hooks::class, 'isVersionSupported')->invoke($hooks))->toBeTrue();
});

test('elementor registers the widget in the category of the plugin', function (string $name, string $className) {
    $widget = Plugin::$instance->widgets_manager->get_widget_types($name);

    expect($widget)->toBeInstanceOf($className)
        ->and($widget->get_categories())->toBe(['site-reviews'])
        ->and(Plugin::$instance->elements_manager->get_categories()['site-reviews']['title'])->toBe('Site Reviews');
})->with('widgets');

test('elementor registers the two controls of the plugin', function () {
    expect(Plugin::$instance->controls_manager->get_control('multi_switcher'))->toBeInstanceOf(MultiSwitcher::class)
        ->and(Plugin::$instance->controls_manager->get_control('select2_ajax'))->toBeInstanceOf(Select2Ajax::class);
});

test('elementor has a control type for each control of the widget', function (string $name) {
    $controls = Plugin::$instance->widgets_manager->get_widget_types($name)->get_controls();

    expect($controls)->toHaveKey('shortcode_id')
        ->and($controls)->not->toHaveKey('id')
        ->and($controls['hide']['type'])->toBe('multi_switcher');
    foreach ($controls as $control) {
        expect(Plugin::$instance->controls_manager->get_control($control['type']))->not->toBeFalse($control['name']);
    }
})->with('widgets');

test('elementor renders the widget inside its wrapper', function (string $name, string $className, string $wrapper) {
    createReview(['rating' => 5, 'title' => 'A real Elementor']);

    $html = elementorRender($name);

    expect($html)->toStartWith('<div class="elementor-element elementor-element-glsrxx1 ')
        ->and($html)->toContain("data-widget_type=\"{$name}.default\"")
        ->and($html)->toContain("<div class=\"glsr-elementor-glsrxx1 {$wrapper}\">")
        ->and($html)->toContain('data-from="elementor"');
})->with('widgets');

test('a hide option turned on hides that part of the review', function () {
    createReview(['rating' => 5, 'title' => 'A real Elementor']);

    expect(elementorRender('site_reviews'))->toContain('A real Elementor')
        ->and(elementorRender('site_reviews', ['hide' => 'title']))->not->toContain('A real Elementor');
});

test('a post chosen in the search control assigns the reviews shown', function () {
    $postId = createPost();
    createReview(['assigned_posts' => $postId, 'rating' => 5, 'title' => 'Assigned review']);
    createReview(['rating' => 5, 'title' => 'Other review']);

    $html = elementorRender('site_reviews', ['assigned_posts' => [(string) $postId]]);

    expect($html)->toContain('Assigned review')
        ->and($html)->not->toContain('Other review');
});

test('the ID and class options are set on the shortcode', function () {
    createReview(['rating' => 5]);

    $html = elementorRender('site_reviews', ['shortcode_class' => 'my-class', 'shortcode_id' => 'my-id']);

    expect($html)->toContain('id="my-id"')
        ->and($html)->toContain('my-class');
});

test('a rating colour adds its class to the widget and its variable to the stylesheet of the page', function () {
    createReview(['rating' => 5]);
    Plugin::$instance->kits_manager::create_default_kit(); // a page's stylesheet needs the site settings
    $settings = ['style_rating_color' => '#ff0000'];
    $postId = createPost(['post_type' => 'page']);
    update_post_meta($postId, '_elementor_edit_mode', 'builder');
    update_post_meta($postId, '_elementor_data', wp_slash(wp_json_encode([elementorElement('site_reviews', $settings)])));

    $css = \Elementor\Core\Files\CSS\Post::create($postId)->get_content();

    expect(elementorRender('site_reviews'))->not->toContain('has-rating-color')
        ->and(elementorRender('site_reviews', $settings))->toContain('has-rating-color')
        ->and($css)->toContain('.glsr-elementor-glsrxx1 .glsr:not([data-theme]){--glsr-review-star-bg:#ff0000;}');
});

test('elementor runs the search of the plugin as one of its ajax actions', function () {
    wp_set_current_user(createUser(['role' => 'editor']));
    $review = createReview(['rating' => 5, 'title' => 'Searchable']);
    $ajax = Plugin::$instance->common->get_component('ajax');
    do_action('elementor/ajax/register_actions', $ajax);
    $actions = (new \ReflectionProperty($ajax, 'ajax_actions'))->getValue($ajax);

    $found = call_user_func($actions['glsr_elementor_ajax_query']['callback'], [
        'option' => 'post_id',
        'search' => 'Searchable',
        'shortcode' => 'site_review',
    ]);
    $selected = call_user_func($actions['glsr_elementor_ajax_query_selected']['callback'], [
        'id' => (string) $review->ID,
        'option' => 'post_id',
        'shortcode' => 'site_review',
    ]);

    expect($found['results'])->toBe([['id' => $review->ID, 'text' => 'Searchable']])
        ->and($selected)->toBe([$review->ID => 'Searchable']);
});
