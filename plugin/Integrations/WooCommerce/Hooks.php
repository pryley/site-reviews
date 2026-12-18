<?php

namespace GeminiLabs\SiteReviews\Integrations\WooCommerce;

use GeminiLabs\SiteReviews\Integrations\AbstractHooks;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\Controller;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\ExperimentsController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\FeedController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\ImportController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\IntegrationController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\MainController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\OrderReviewsController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\ProductController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\RestApiController;

class Hooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(Controller::class, [
            ['declareHposCompatibility', 'before_woocommerce_init'],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/enabled', 10, 3],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/style', 10, 3],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/summary', 10, 3],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/reviews', 10, 3],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/form', 10, 3],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/sorting', 10, 3],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/display_empty', 10, 3],
            ['filterOrphanedOptions', 'site-reviews/option/addon/woocommerce/wp_comments', 10, 3],
            ['filterSettings', 'site-reviews/settings'],
            ['filterSettingsCallback', 'site-reviews/settings/sanitize', 10, 2],
            ['filterSubsubsub', 'site-reviews/integration/subsubsub'],
            ['renderNotice', 'admin_init'],
            ['renderSettings', 'site-reviews/settings/woocommerce'],
        ]);
        $this->hook(FeedController::class, [
            ['filterSettingForm', 'site-reviews/setting-form/config'],
            ['toggleFeed', 'site-reviews/settings/updated'],
        ]);
        $this->hook(ImportController::class, [
            ['filterImportStages', 'site-reviews/import/stages', 10, 2],
            ['filterTools', 'site-reviews/tools/general'],
        ]);
        if ($this->isEnabled()) {
            $this->runIfEnabled();
        }
    }

    public function runIfEnabled(): void
    {
        remove_action('comment_post', ['WC_Comments', 'add_comment_purchase_verification'], 10);
        remove_action('wp_update_comment_count', ['WC_Comments', 'clear_transients'], 10); // before 11.4
        remove_action('wp_update_comment_count', ['WC_Comments', 'maybe_update_product_average_rating'], 10);
        remove_filter('comments_open', ['WC_Comments', 'comments_open'], 10);
        if ('yes' === $this->option('integrations.woocommerce.wp_comments')) {
            $this->hook(ExperimentsController::class, [
                ['filterProductCommentMeta', 'get_comment_metadata', 20, 4],
                ['filterProductCommentsQuery', 'comments_pre_query', 20, 2],
            ]);
        }
        $this->hook(FeedController::class, [
            ['filterPostTypes', 'site-reviews/google-feed/post_types'],
            ['filterProduct', 'site-reviews/google-feed/product', 10, 2],
            ['filterReview', 'site-reviews/google-feed/review', 10, 2],
        ]);
        $this->hook(IntegrationController::class, [
            ['filterDiviDynamicAssetsList', 'divi_frontend_assets_dynamic_assets_global_assets_list', 10, 2],
        ]);
        $this->hook(MainController::class, [
            ['enqueueInlineAdminStyles', 'admin_enqueue_scripts', 20],
            ['filterInlineStyles', 'site-reviews/enqueue/public/inline-styles', 20],
            ['filterMenuPendingCount', 'woocommerce_product_reviews_pending_count'],
            ['filterProductCommentStatus', 'get_default_comment_status', 10, 3],
            ['filterProductSettings', 'woocommerce_get_settings_products', 10, 2],
            ['filterRankmathSchemaPreview', 'site-reviews/schema/generate', 10, 2],
            ['filterRatingOption', 'option_woocommerce_enable_review_rating'],
            ['filterRatingOption', 'option_woocommerce_review_rating_required'],
            ['filterReviewAuthorTagValue', 'site-reviews/review/value/author', 10, 2],
            ['filterReviewCallbackHasVerifiedOwner', 'site-reviews/review/call/hasVerifiedOwner'],
            ['filterReviewCallbackProduct', 'site-reviews/review/call/product'],
            ['redirectProductReviews', 'admin_init'],
            ['registerElementorWidgets', 'elementor/widgets/register', 20],
            ['registerWidgets', 'widgets_init', 20],
            ['removeCommentSupport', 'admin_init'],
            ['renderNotice', 'admin_notices'],
            ['verifyProductOwner', 'site-reviews/review/created', 20],
        ]);
        $this->hook(OrderReviewsController::class, [
            ['convertSubmittedReviews', 'woocommerce_review_order_submitted', 10, 2],
            ['filterEligibleItems', 'woocommerce_review_order_eligible_items', 10, 2],
        ]);
        $this->hook(ProductController::class, [
            ['filterCommentsTemplate', 'comments_template', 50],
            ['filterGetRatingHtml', 'woocommerce_product_get_rating_html', 20, 3],
            ['filterGetStarRatingHtml', 'woocommerce_get_star_rating_html', 10, 3],
            ['filterProductAverageRating', 'woocommerce_product_get_average_rating', 10, 2],
            ['filterProductDataTabs', 'woocommerce_product_data_tabs'],
            ['filterProductMetaQuery', 'woocommerce_product_query_meta_query', 20],
            ['filterProductPostClauses', 'woocommerce_get_catalog_ordering_args', 20, 2],
            ['filterProductRatingCounts', 'woocommerce_product_get_rating_counts', 10, 2],
            ['filterProductReviewCount', 'woocommerce_product_get_review_count', 10, 2],
            ['filterProductReviewsBlock', 'render_block_woocommerce/product-reviews', 10, 2],
            ['filterProductTabs', 'woocommerce_product_tabs', 50],
            ['filterProductTaxQuery', 'woocommerce_product_query_tax_query', 20],
            ['filterStructuredData', 'woocommerce_structured_data_product', 10, 2],
            ['filterWidgetArgsTopRatedProducts', 'woocommerce_top_rated_products_widget_args'],
            ['filterWoocommerceTemplate', 'wc_get_template', 20, 2],
            ['modifyProductQuery', 'pre_get_posts'],
            ['printInlineStyle', 'admin_head'],
            ['registerMetaboxes', 'add_meta_boxes_product', 20],
            ['renderBulkEditField', 'bulk_edit_custom_box', 10, 2],
            ['renderLoopRating', 'site-reviews/woocommerce/render/loop/rating', 5],
            ['renderProductDataPanel', 'woocommerce_product_data_panels'],
            ['renderQuickEditField', 'quick_edit_custom_box', 5, 2],
            ['renderSingleProductRating', 'site-reviews/woocommerce/render/single-product/rating', 5],
            ['renderSingleProductReviews', 'site-reviews/woocommerce/render/single-product-reviews', 5],
            ['updateProductData', 'woocommerce_admin_process_product_object'],
            ['updateProductRatingCounts', 'site-reviews/ratings/count/post', 10, 2],
        ]);
        $this->hook(RestApiController::class, [
            ['filterRestEndpoints', 'rest_endpoints'],
            ['filterRestNamespaces', 'woocommerce_rest_api_get_rest_namespaces'],
            ['filterSqlJoin', 'site-reviews/query/sql/join', 10, 3],
            ['filterSqlOrderBy', 'site-reviews/query/sql/order-by', 10, 3],
        ]);
    }

    protected function isEnabled(): bool
    {
        return $this->isInstalled()
            && 'yes' === $this->option('integrations.woocommerce.enabled')
            && 'yes' === get_option('woocommerce_enable_reviews', 'yes')
            && !wp_installing(); // because rest_preload_api_request runs during woo updates
    }

    protected function isInstalled(): bool
    {
        return class_exists('WooCommerce')
            && function_exists('WC');
    }
}
