<?php

namespace GeminiLabs\SiteReviews\Integrations\SureCart\Controllers;

use GeminiLabs\SiteReviews\Controllers\AbstractController;
use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\GoogleFeed;
use GeminiLabs\SiteReviews\Review;

class FeedController extends AbstractController
{
    /**
     * @filter site-reviews/google-feed/post_types
     */
    public function filterPostTypes(array $postTypes): array
    {
        $postTypes[] = 'sc_product';
        return $postTypes;
    }

    /**
     * Add the SKUs of a product and its variants.
     *
     * @filter site-reviews/google-feed/product
     */
    public function filterProduct(array $values, int $postId): array
    {
        if ('sc_product' !== get_post_type($postId)) {
            return $values;
        }
        if (!$product = sc_get_product($postId)) {
            return $values;
        }
        $values['skus'][] = (string) $product->sku; // @phpstan-ignore-line
        foreach ($product->variants->data ?? [] as $variant) {
            $values['skus'][] = (string) $variant->sku;
        }
        return $values;
    }

    /**
     * @filter site-reviews/google-feed/review
     */
    public function filterReview(array $values, Review $review): array
    {
        // don't call the SureCart API for each review
        $verified = glsr(PostMeta::class)->get($review->ID, '_sc_verified');
        if ('' !== $verified && $this->hasProduct($review)) {
            $values['is_verified_purchase'] = !empty($values['is_verified_purchase']) || $verified;
        }
        return $values;
    }

    /**
     * @filter site-reviews/setting-form/config
     */
    public function filterSettingForm(array $config): array
    {
        $path = 'settings.integrations.surecart.google_feed';
        if (isset($config[$path]) && in_array('sc_product', glsr(GoogleFeed::class)->postTypes())) {
            $config[$path]['description'] = glsr(GoogleFeed::class)->status();
        }
        return $config;
    }

    /**
     * @action site-reviews/settings/updated
     */
    public function toggleFeed(array $options): void
    {
        $path = 'settings.integrations.surecart';
        $isEnabled = 'yes' === Arr::get($options, "{$path}.enabled")
            && 'yes' === Arr::get($options, "{$path}.google_feed");
        if ($isEnabled) {
            glsr(GoogleFeed::class)->enable('sc_product');
        } else {
            glsr(GoogleFeed::class)->disable('sc_product');
        }
    }

    /**
     * Check if a review is assigned to a product.
     */
    protected function hasProduct(Review $review): bool
    {
        return in_array('sc_product', array_map('get_post_type', $review->assigned_posts));
    }
}
