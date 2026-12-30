<?php

use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\ImportController;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Tests\InteractsWithAjax;

use function GeminiLabs\SiteReviews\Tests\createUser;

uses(InteractsWithAjax::class)->group('plugin');

afterEach(function () {
    $this->tearDownAjax();
});

test('the product review tools need the permission of the Tools page', function () {
    $this->setUpAjax();
    wp_set_current_user(createUser(['role' => 'contributor']));

    foreach (['importProductReviewsAjax', 'migrateProductRatingsAjax'] as $method) {
        $response = $this->jsonSentBy(fn () => glsr(ImportController::class)->$method(new Request()));
        expect($response['success'])->toBeFalse()
            ->and($response['data']['notices'])->toContain('You do not have permission to import reviews.');
    }
});
