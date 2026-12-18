<?php

use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Integrations\SureCart\Controllers\ProductController;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The verified owner of a SureCart review. The purchase check calls SureCart's API, so the result
 * of the check is set here and the API error can only be checked on a site with the real plugin.
 */

beforeEach(function () {
    resetPluginState();
    register_post_type('sc_product', ['public' => true]);
});

afterEach(function () {
    unregister_post_type('sc_product');
});

function sureCartControllerWithPurchaseCheck(?bool $result): ProductController
{
    return new class($result) extends ProductController {
        public ?bool $result;

        public function __construct(?bool $result)
        {
            $this->result = $result;
        }

        protected function isProductOwner(int $userId, int $productId): ?bool
        {
            return $this->result;
        }
    };
}

test('a purchase check that fails is not stored and the review is not verified', function () {
    $review = createReview(['assigned_posts' => createPost(['post_type' => 'sc_product'])]);

    expect(sureCartControllerWithPurchaseCheck(null)->filterReviewCallbackHasProductOwner($review))->toBeFalse()
        ->and(glsr(PostMeta::class)->get($review->ID, '_sc_verified'))->toBe('');

    // the next check reaches SureCart and its result is kept
    expect(sureCartControllerWithPurchaseCheck(true)->filterReviewCallbackHasProductOwner($review))->toBeTrue()
        ->and(sureCartControllerWithPurchaseCheck(false)->filterReviewCallbackHasProductOwner($review))->toBeTrue();
});

test('a purchase check that finds nothing is stored', function () {
    $review = createReview(['assigned_posts' => createPost(['post_type' => 'sc_product'])]);

    expect(sureCartControllerWithPurchaseCheck(false)->filterReviewCallbackHasProductOwner($review))->toBeFalse()
        ->and(sureCartControllerWithPurchaseCheck(true)->filterReviewCallbackHasProductOwner($review))->toBeFalse();
});
