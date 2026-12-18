<?php

namespace GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers;

use GeminiLabs\SiteReviews\Controllers\AbstractController;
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
        $postTypes[] = 'product';
        return $postTypes;
    }

    /**
     * Add the GTINs, SKUs and brands of a product and its variations.
     *
     * @filter site-reviews/google-feed/product
     */
    public function filterProduct(array $values, int $postId): array
    {
        $product = wc_get_product($postId);
        if (!$product instanceof \WC_Product) {
            return $values;
        }
        $products = [$product];
        if ($product->is_type('variable')) {
            $variations = array_filter(array_map('wc_get_product', $product->get_children()));
            $products = array_merge($products, $variations);
        }
        foreach ($products as $item) {
            $values['gtins'][] = (string) preg_replace('/\D/', '', (string) $item->get_global_unique_id());
            $values['skus'][] = (string) $item->get_sku();
        }
        $brands = get_the_terms($postId, 'product_brand');
        $values['brands'] = is_array($brands) ? wp_list_pluck($brands, 'name') : [];
        return $values;
    }

    /**
     * @filter site-reviews/google-feed/review
     */
    public function filterReview(array $values, Review $review): array
    {
        if ($this->hasProduct($review)) {
            $values['is_verified_purchase'] = !empty($values['is_verified_purchase'])
                || $review->hasVerifiedOwner(); // @phpstan-ignore-line
        }
        return $values;
    }

    /**
     * @filter site-reviews/setting-form/config
     */
    public function filterSettingForm(array $config): array
    {
        $path = 'settings.integrations.woocommerce.google_feed';
        if (isset($config[$path]) && in_array('product', glsr(GoogleFeed::class)->postTypes())) {
            $config[$path]['description'] = glsr(GoogleFeed::class)->status();
        }
        return $config;
    }

    /**
     * @action site-reviews/settings/updated
     */
    public function toggleFeed(array $options): void
    {
        $path = 'settings.integrations.woocommerce';
        $isEnabled = 'yes' === Arr::get($options, "{$path}.enabled")
            && 'yes' === Arr::get($options, "{$path}.google_feed");
        if ($isEnabled) {
            glsr(GoogleFeed::class)->enable('product');
        } else {
            glsr(GoogleFeed::class)->disable('product');
        }
    }

    /**
     * Check if a review is assigned to a product.
     */
    protected function hasProduct(Review $review): bool
    {
        return in_array('product', array_map('get_post_type', $review->assigned_posts));
    }
}
