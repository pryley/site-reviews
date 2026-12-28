<?php

/*
 * tests/bin/check-woocommerce.php is run by hand against a real WooCommerce, where every entry
 * of the real manifest is found. A check that finds everything proves nothing about what it
 * reports when something is removed, so these run it against a small WooCommerce written here.
 */

uses()->group('plugin');

/**
 * A WooCommerce folder with one thing of each kind that the manifest below names.
 *
 * @param array<string, string> $changes the files to replace, and to remove when empty
 */
function wooCommerceFixture(array $changes = []): string
{
    $dir = sys_get_temp_dir().'/glsr-woocommerce-'.getmypid();
    exec(sprintf('rm -rf %s', escapeshellarg($dir)));
    $files = array_filter(array_merge([
        'assets/css/woocommerce.css' => '.woocommerce-product-rating{line-height:2}',
        'includes/abstract-wc-widget.php' => "<?php\nabstract class WC_Widget extends WP_Widget {\n\tpublic function widget_start( \$args ) {}\n}\n",
        'includes/class-wc-comments.php' => "<?php\nclass WC_Comments {\n\tpublic static function init() {\n\t\tadd_action( 'comment_post', array( __CLASS__, 'add_comment_purchase_verification' ) );\n\t}\n}\n",
        'includes/class-wc-widget-rating-filter.php' => "<?php\nclass WC_Widget_Rating_Filter extends WC_Widget {\n\tpublic function widget( \$args, \$instance ) {}\n}\n",
        'includes/wc-functions.php' => "<?php\nfunction woocommerce_wp_checkbox( \$field ) {\n\treturn get_option( 'woocommerce_enable_reviews' );\n}\n",
        'src/StoreApi/Routes/V1/AbstractRoute.php' => "<?php\nnamespace Automattic\\WooCommerce\\StoreApi\\Routes\\V1;\nabstract class AbstractRoute {\n\tprotected function prepare_item_for_response( \$item ) {}\n}\n",
        'src/StoreApi/Routes/V1/ProductReviews.php' => "<?php\nnamespace Automattic\\WooCommerce\\StoreApi\\Routes\\V1;\nclass ProductReviews extends AbstractRoute {\n\tprotected function get_route_response( \$request ) {}\n}\n",
        'templates/loop/rating.php' => "<?php\necho apply_filters( 'woocommerce_product_get_rating_html', '' );\n",
        'woocommerce.php' => "<?php\n/**\n * Plugin Name: WooCommerce\n * Version: 99.1.0\n */\n",
    ], $changes));
    foreach ($files as $relative => $contents) {
        $path = "{$dir}/{$relative}";
        is_dir(dirname($path)) || mkdir(dirname($path), 0755, true);
        file_put_contents($path, $contents);
    }
    file_put_contents("{$dir}/manifest.php", "<?php\nreturn ".var_export([
        'classes' => [
            'Automattic\WooCommerce\StoreApi\Routes\V1\ProductReviews' => ['get_route_response', 'prepare_item_for_response'],
            'WC_Widget_Rating_Filter' => ['widget', 'widget_start'],
        ],
        'files' => ['templates/loop/rating.php'],
        'functions' => ['woocommerce_wp_checkbox'],
        'hooks' => ['woocommerce_product_get_rating_html'],
        'markup' => ['woocommerce-product-rating'],
        'options' => ['woocommerce_enable_reviews'],
        'patterns' => [
            'the callback on comment_post' => 'add_action\( "comment_post", array\( __CLASS__, "add_comment_purchase_verification" \) \)',
        ],
    ], true).";\n");
    return $dir;
}

/**
 * @return array{0: int, 1: string[]} the exit status and the lines printed
 */
function wooCommerceCheck(string $dir, string $manifest = ''): array
{
    $script = dirname(__DIR__, 2).'/bin/check-woocommerce.php';
    exec(sprintf('XDEBUG_MODE=off %s %s %s %s 2>&1',
        escapeshellarg(PHP_BINARY),
        escapeshellarg($script),
        escapeshellarg($dir),
        escapeshellarg($manifest ?: "{$dir}/manifest.php")
    ), $output, $status);
    return [$status, $output];
}

test('a WooCommerce that has every entry passes', function () {
    [$status, $output] = wooCommerceCheck(wooCommerceFixture());

    expect($status)->toBe(0);
    expect($output)->toBe(['All 12 entries were found in WooCommerce 99.1.0.']); // a method of a parent class is one of them
});

test('each kind of entry is reported when WooCommerce no longer has it', function (string $file, string $contents, string $line) {
    [$status, $output] = wooCommerceCheck(wooCommerceFixture([$file => $contents]));

    expect($status)->toBe(1);
    expect($output)->toBe([$line, '1 of 12 entries are gone or deprecated in WooCommerce 99.1.0.']);
})->with([
    'a callback registered with another priority' => [
        'includes/class-wc-comments.php',
        "<?php\nclass WC_Comments {\n\tpublic static function init() {\n\t\tadd_action( 'comment_post', array( __CLASS__, 'add_comment_purchase_verification' ), 20 );\n\t}\n}\n",
        'GONE        patterns   the callback on comment_post',
    ],
    'a function' => [
        'includes/wc-functions.php',
        "<?php\nfunction woocommerce_wp_checkbox_field( \$field ) {\n\treturn get_option( 'woocommerce_enable_reviews' );\n}\n",
        'GONE        functions  woocommerce_wp_checkbox()',
    ],
    'a method of a parent class' => [
        'src/StoreApi/Routes/V1/AbstractRoute.php',
        "<?php\nnamespace Automattic\\WooCommerce\\StoreApi\\Routes\\V1;\nabstract class AbstractRoute {\n}\n",
        'GONE        classes    Automattic\WooCommerce\StoreApi\Routes\V1\ProductReviews::prepare_item_for_response()',
    ],
    'a hook that is deprecated' => [
        'templates/loop/rating.php',
        "<?php\necho apply_filters_deprecated( 'woocommerce_product_get_rating_html', array( '' ), '99.0' );\n",
        'DEPRECATED  hooks      woocommerce_product_get_rating_html',
    ],
    'a hook that is renamed' => [
        'templates/loop/rating.php',
        "<?php\necho apply_filters( 'woocommerce_product_rating_html', '' );\n",
        'GONE        hooks      woocommerce_product_get_rating_html',
    ],
    'a markup class' => [
        'assets/css/woocommerce.css',
        '.wc-product-rating{line-height:2}',
        'GONE        markup     woocommerce-product-rating',
    ],
    'a method' => [
        'includes/class-wc-widget-rating-filter.php',
        "<?php\nclass WC_Widget_Rating_Filter extends WC_Widget {\n\tpublic function render( \$args, \$instance ) {}\n}\n",
        'GONE        classes    WC_Widget_Rating_Filter::widget()',
    ],
    'an option' => [
        'includes/wc-functions.php',
        "<?php\nfunction woocommerce_wp_checkbox( \$field ) {\n\treturn get_option( 'woocommerce_reviews' );\n}\n",
        'GONE        options    woocommerce_enable_reviews',
    ],
]);

test('a removed class is reported with its methods', function () {
    [$status, $output] = wooCommerceCheck(wooCommerceFixture(['includes/class-wc-widget-rating-filter.php' => '']));

    expect($status)->toBe(1);
    expect($output)->toBe([
        'GONE        classes    WC_Widget_Rating_Filter',
        'GONE        classes    WC_Widget_Rating_Filter::widget()',
        'GONE        classes    WC_Widget_Rating_Filter::widget_start()',
        '3 of 12 entries are gone or deprecated in WooCommerce 99.1.0.',
    ]);
});

test('a removed file and the hook it fired are both reported', function () {
    [$status, $output] = wooCommerceCheck(wooCommerceFixture(['templates/loop/rating.php' => '']));

    expect($status)->toBe(1);
    expect($output)->toBe([
        'GONE        files      templates/loop/rating.php',
        'GONE        hooks      woocommerce_product_get_rating_html',
        '2 of 12 entries are gone or deprecated in WooCommerce 99.1.0.',
    ]);
});

test('a folder without WooCommerce and a manifest with a mistake stop the check', function () {
    $dir = wooCommerceFixture();

    expect(wooCommerceCheck("{$dir}/templates"))->toBe([2, ["WooCommerce was not found in [{$dir}/templates]."]]);

    file_put_contents("{$dir}/unknown.php", "<?php\nreturn ['selectors' => ['commentlist']];\n");
    expect(wooCommerceCheck($dir, "{$dir}/unknown.php"))->toBe([2, ['The manifest has an unknown section [selectors].']]);

    file_put_contents("{$dir}/regex.php", "<?php\nreturn ['patterns' => ['a callback' => 'add_action(']];\n");
    expect(wooCommerceCheck($dir, "{$dir}/regex.php"))->toBe([2, ['The pattern of [a callback] is not a valid regex.']]);
});

test('the manifest of the integration has no mistake', function () {
    // every entry is gone from a folder that only has woocommerce.php, which is exit 1 and not 2
    $dir = wooCommerceFixture();
    exec(sprintf('rm -rf %s %s %s %s', ...array_map(fn ($folder) => escapeshellarg("{$dir}/{$folder}"), ['assets', 'includes', 'src', 'templates'])));
    $manifest = dirname(__DIR__, 2).'/bin/woocommerce-manifest.php';

    [$status, $output] = wooCommerceCheck($dir, $manifest);

    expect($status)->toBe(1);
    expect(end($output))->toMatch('/^(\d+) of \1 entries are gone or deprecated in WooCommerce 99\.1\.0\.$/');
    foreach (require $manifest as $section => $entries) {
        $sorted = $entries;
        if (array_is_list($entries)) {
            sort($sorted, SORT_FLAG_CASE | SORT_STRING);
        } else {
            ksort($sorted, SORT_FLAG_CASE | SORT_STRING);
        }
        expect($entries)->toBe($sorted, "the [{$section}] section is sorted");
    }
});
