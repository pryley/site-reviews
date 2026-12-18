<?php

use GeminiLabs\SiteReviews\Controllers\QueueController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\FeedController;
use GeminiLabs\SiteReviews\Modules\GoogleFeed;
use GeminiLabs\SiteReviews\Modules\Html\SettingForm;

use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\enableWooCommerceIntegration;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\wooCompletedOrder;
use function GeminiLabs\SiteReviews\Tests\wooProduct;

/*
 * The Google product reviews feed of a WooCommerce store: the setting that turns it on, and the
 * product numbers Google matches a review by. A barcode usually sits on a variation, while a
 * review is assigned to the product, so the entry lists the numbers of both.
 */

beforeEach(function () {
    resetPluginState();
    enableWooCommerceIntegration();
    glsr(GoogleFeed::class)->remove();
});

afterEach(function () {
    glsr(GoogleFeed::class)->remove();
});

function wooFeedXml(): \SimpleXMLElement
{
    glsr(QueueController::class)->writeGoogleFeed();
    return new \SimpleXMLElement((string) file_get_contents(glsr(GoogleFeed::class)->path()));
}

function wooFeedOptions(string $enabled, string $feed): array
{
    return ['settings' => ['integrations' => ['woocommerce' => ['enabled' => $enabled, 'google_feed' => $feed]]]];
}

test('saving the setting on enables the feed for products', function () {
    glsr(FeedController::class)->toggleFeed(wooFeedOptions('yes', 'yes'));

    expect(glsr(GoogleFeed::class)->postTypes())->toBe(['product']);
});

test('saving the setting off, or the integration off, removes the feed', function (string $enabled, string $feed) {
    glsr(GoogleFeed::class)->enable('product');

    glsr(FeedController::class)->toggleFeed(wooFeedOptions($enabled, $feed));

    expect(glsr(GoogleFeed::class)->isEnabled())->toBeFalse();
})->with([
    'the feed off' => ['yes', 'no'],
    'the integration off' => ['no', 'yes'],
]);

test('the setting shows the feed status only while the feed is on', function () {
    $path = 'settings.integrations.woocommerce.google_feed';
    $config = [$path => ['label' => 'Enable Google Reviews Feed?']];

    expect(glsr(FeedController::class)->filterSettingForm($config)[$path])->not->toHaveKey('description');

    glsr(GoogleFeed::class)->enable('product');

    expect(glsr(FeedController::class)->filterSettingForm($config)[$path]['description'])
        ->toContain(esc_url(glsr(GoogleFeed::class)->url()));
});

test('the setting is a row of the WooCommerce integration', function () {
    expect(glsr(SettingForm::class)->config())->toHaveKey('settings.integrations.woocommerce.google_feed');
});

test('a product review carries the product\'s GTIN, SKU and brand', function () {
    $product = wooProduct(['name' => 'Blue Mug']);
    $product->set_sku('MUG-BLUE');
    $product->set_global_unique_id('0001234560001-2');
    $product->save();
    wp_set_object_terms($product->get_id(), 'Acme', 'product_brand');
    createReview(['assigned_posts' => $product->get_id()]);
    glsr(GoogleFeed::class)->enable('product');

    $entry = wooFeedXml()->reviews->review[0];
    $ids = $entry->products->product->product_ids;

    expect(array_map('strval', $ids->xpath('gtins/gtin')))->toBe(['00012345600012'])
        ->and(array_map('strval', $ids->xpath('skus/sku')))->toBe(['MUG-BLUE'])
        ->and(array_map('strval', $ids->xpath('brands/brand')))->toBe(['Acme'])
        ->and((string) $entry->products->product->product_name)->toBe('Blue Mug')
        ->and((string) $entry->products->product->product_url)->toBe(get_permalink($product->get_id()));
});

test('a product review carries the numbers of every variation', function () {
    $product = new \WC_Product_Variable();
    $product->set_name('Shirt');
    $product->set_sku('SHIRT');
    $product->set_status('publish');
    $product->save();
    foreach (['S' => '00012345600012', 'M' => '00012345600029'] as $size => $gtin) {
        $variation = new \WC_Product_Variation();
        $variation->set_parent_id($product->get_id());
        $variation->set_regular_price('10');
        $variation->set_sku("SHIRT-{$size}");
        $variation->set_global_unique_id($gtin);
        $variation->save();
    }
    createReview(['assigned_posts' => $product->get_id()]);
    glsr(GoogleFeed::class)->enable('product');

    $ids = wooFeedXml()->reviews->review[0]->products->product->product_ids;

    expect(array_map('strval', $ids->xpath('gtins/gtin')))->toBe(['00012345600012', '00012345600029'])
        ->and(array_map('strval', $ids->xpath('skus/sku')))->toBe(['SHIRT', 'SHIRT-S', 'SHIRT-M']);
});

test('a grouped product does not carry the numbers of the products in it', function () {
    $child = wooProduct();
    $child->set_sku('FORK');
    $child->set_global_unique_id('00012345600012');
    $child->save();
    $product = new \WC_Product_Grouped();
    $product->set_name('Cutlery');
    $product->set_sku('SET');
    $product->set_status('publish');
    $product->set_children([$child->get_id()]);
    $product->save();
    createReview(['assigned_posts' => $product->get_id()]);
    glsr(GoogleFeed::class)->enable('product');

    $ids = wooFeedXml()->reviews->review[0]->products->product->product_ids;

    expect(array_map('strval', $ids->xpath('skus/sku')))->toBe(['SET'])
        ->and($ids->xpath('gtins/gtin'))->toBe([]);
});

test('a product without numbers is matched by its address', function () {
    $product = wooProduct();
    createReview(['assigned_posts' => $product->get_id()]);
    glsr(GoogleFeed::class)->enable('product');

    $entry = wooFeedXml()->reviews->review[0];

    expect(isset($entry->products->product->product_ids))->toBeFalse()
        ->and((string) $entry->review_url)->toBe(get_permalink($product->get_id()));
});

test('each review is marked as a verified purchase or not', function () {
    $product = wooProduct();
    wooCompletedOrder($product, 'buyer@example.org');
    $bought = createReview(['assigned_posts' => $product->get_id(), 'email' => 'buyer@example.org']);
    $other = createReview(['assigned_posts' => $product->get_id(), 'email' => 'visitor@example.org']);
    glsr(GoogleFeed::class)->enable('product');

    $xml = wooFeedXml();
    $verified = [];
    foreach ($xml->reviews->review as $entry) {
        $verified[(string) $entry->review_id] = (string) $entry->is_verified_purchase;
    }

    expect($verified)->toBe([
        (string) $bought->ID => 'true',
        (string) $other->ID => 'false',
    ]);
});
