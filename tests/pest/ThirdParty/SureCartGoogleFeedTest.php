<?php

use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Integrations\SureCart\Controllers\FeedController;
use GeminiLabs\SiteReviews\Modules\GoogleFeed;
use GeminiLabs\SiteReviews\Modules\Html\SettingForm;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The Google product reviews feed of a SureCart store. The stub of sc_get_product() returns nothing,
 * so the SKUs can only be checked on a site with the real plugin.
 */

beforeEach(function () {
    resetPluginState();
    register_post_type('sc_product', ['public' => true]);
    glsr(GoogleFeed::class)->remove();
});

afterEach(function () {
    glsr(GoogleFeed::class)->remove();
    unregister_post_type('sc_product');
});

function sureCartFeedOptions(string $enabled, string $feed): array
{
    return ['settings' => ['integrations' => ['surecart' => ['enabled' => $enabled, 'google_feed' => $feed]]]];
}

test('the SureCart setting turns the feed of its products on and off', function () {
    glsr(GoogleFeed::class)->enable('product');

    glsr(FeedController::class)->toggleFeed(sureCartFeedOptions('yes', 'yes'));
    expect(glsr(GoogleFeed::class)->postTypes())->toBe(['product', 'sc_product']);

    glsr(FeedController::class)->toggleFeed(sureCartFeedOptions('no', 'yes'));
    expect(glsr(GoogleFeed::class)->postTypes())->toBe(['product']);
});

test('the SureCart setting shows the feed status only while its products are in the feed', function () {
    $path = 'settings.integrations.surecart.google_feed';
    expect(glsr(SettingForm::class)->config())->toHaveKey($path);
    $config = [$path => ['label' => 'Enable Google Reviews Feed?']];

    glsr(GoogleFeed::class)->enable('product');
    expect(glsr(FeedController::class)->filterSettingForm($config)[$path])->not->toHaveKey('description');

    glsr(GoogleFeed::class)->enable('sc_product');
    expect(glsr(FeedController::class)->filterSettingForm($config)[$path])->toHaveKey('description');
});

test('a SureCart review is marked verified only when its owner was checked', function () {
    $controller = glsr(FeedController::class);
    $review = createReview(['assigned_posts' => createPost(['post_type' => 'sc_product'])]);
    glsr(PostMeta::class)->set($review->ID, '_sc_verified', '');
    expect($controller->filterReview([], $review))->toBe([]);

    glsr(PostMeta::class)->set($review->ID, '_sc_verified', 1);
    expect($controller->filterReview([], $review))->toBe(['is_verified_purchase' => true]);

    glsr(PostMeta::class)->set($review->ID, '_sc_verified', 0);
    expect($controller->filterReview([], $review))->toBe(['is_verified_purchase' => false]);

    $other = createReview(['assigned_posts' => createPost()]);
    glsr(PostMeta::class)->set($other->ID, '_sc_verified', 1);
    expect($controller->filterReview([], $other))->toBe([]);
});
