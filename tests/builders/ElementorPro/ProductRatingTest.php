<?php

use Elementor\Core\Frontend\Performance;
use Elementor\Plugin;
use ElementorPro\Modules\Woocommerce\Widgets\Product_Rating;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\MainController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Elementor\Widgets\ProductRating;

use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The Product Rating widget of a real Elementor Pro, which the WooCommerce integration replaces.
 * Elementor Pro only registers it with WooCommerce, so this run loads WooCommerce too.
 */

beforeEach(function () {
    resetPluginState();
});

afterEach(function () {
    $widgets = Plugin::$instance->widgets_manager;
    $widgets->unregister('woocommerce-product-rating');
    $widgets->register(new Product_Rating());
    unset($GLOBALS['product']);
});

test('the integration replaces the Product Rating widget of Elementor Pro', function () {
    $widgets = Plugin::$instance->widgets_manager;
    $before = $widgets->get_widget_types('woocommerce-product-rating');

    glsr(MainController::class)->registerElementorWidgets();
    $after = $widgets->get_widget_types('woocommerce-product-rating');

    expect(get_class($before))->toBe(Product_Rating::class)
        ->and($after)->toBeInstanceOf(ProductRating::class)
        ->and($after->get_title())->toBe($before->get_title())
        ->and($after->get_categories())->toBe($before->get_categories());
});

test('elementor has a control type for each control of the replaced widget', function () {
    $isFrontend = new \ReflectionProperty(Performance::class, 'is_frontend');
    $previous = $isFrontend->getValue();
    $isFrontend->setValue(null, false); // Elementor leaves out the style controls on the frontend
    glsr(MainController::class)->registerElementorWidgets();
    $controls = Plugin::$instance->widgets_manager->get_widget_types('woocommerce-product-rating')->get_controls();
    $isFrontend->setValue(null, $previous);

    expect($controls)->toHaveKeys(['alignment', 'link_color', 'space_between', 'star_size', 'text_typography_typography']);
    foreach ($controls as $control) {
        expect(Plugin::$instance->controls_manager->get_control($control['type']))->not->toBeFalse($control['name']);
    }
});

test('the replaced widget renders the rating of the reviews assigned to the product', function () {
    $product = new \WC_Product_Simple();
    $product->set_name('Test Product');
    $product->set_status('publish');
    $product->save();
    createReview(['assigned_posts' => $product->get_id(), 'rating' => 5]);
    createReview(['assigned_posts' => $product->get_id(), 'rating' => 4]);
    createReview(['rating' => 1]);
    $GLOBALS['post'] = get_post($product->get_id());
    glsr(MainController::class)->registerElementorWidgets();

    ob_start();
    Plugin::$instance->elements_manager->create_element_instance([
        'elType' => 'widget',
        'elements' => [],
        'id' => 'glsrxx1',
        'settings' => [],
        'widgetType' => 'woocommerce-product-rating',
    ])->print_element();
    $html = (string) ob_get_clean();

    expect($html)->toContain('data-widget_type="woocommerce-product-rating.default"')
        ->and($html)->toContain('<div class="woocommerce-product-rating ')
        ->and($html)->toContain('data-rating="4.5"')
        ->and($html)->toContain('<span class="count">2</span> customer reviews');
});
