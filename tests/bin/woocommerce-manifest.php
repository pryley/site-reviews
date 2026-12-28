<?php

/**
 * What plugin/Integrations/WooCommerce and its views and templates use of WooCommerce that
 * PHPStan and the WooCommerce suite cannot see removed. tests/bin/check-woocommerce.php
 * searches a copy of WooCommerce for every entry (run it with `make check:woocommerce`).
 *
 * Not in this manifest: the functions and methods the integration calls from plugin/. PHPStan
 * checks those against the regenerated stub (tests/bin/stubs-manifest.php).
 *
 * - classes: a class and the methods of it that the integration overrides or names in a string
 * - files: a path from the WooCommerce folder
 * - functions: a function a view calls
 * - hooks: a hook WooCommerce fires by name, that the integration listens to or fires as well
 * - markup: a class, id or handle the integration prints or styles
 * - options: an option WooCommerce reads
 * - patterns: a regex for what a plain name cannot find. A space matches any whitespace or
 *   none and a double quote matches either quote, so write one wherever WooCommerce has one.
 */
return [
    'classes' => [
        'Automattic\WooCommerce\Blocks\Utils\BlocksWpQuery' => [],
        'Automattic\WooCommerce\StoreApi\Routes\V1\ProductReviews' => [
            'get_route_response',
            'normalize_query_param',
        ],
        'Automattic\WooCommerce\StoreApi\Routes\V1\Products' => [
            'get_route_response',
        ],
        'Automattic\WooCommerce\StoreApi\Schemas\V1\AbstractSchema' => [
            '__construct',
            'get_item_response',
            'get_properties',
            'get_public_item_schema',
        ],
        'Automattic\WooCommerce\StoreApi\Schemas\V1\ProductReviewSchema' => [],
        'Automattic\WooCommerce\StoreApi\Utilities\ProductQuery' => [
            'prepare_objects_query',
        ],
        'Automattic\WooCommerce\Utilities\FeaturesUtil' => [
            'declare_compatibility',
        ],
        'WC_Comments' => [
            'add_comment_purchase_verification',
            'clear_transients',
            'comments_open',
        ],
        'WC_Query' => [
            'order_by_rating_post_clauses',
        ],
        'WC_REST_Product_Reviews_Controller' => [
            'batch_items',
            'batch_items_permissions_check',
            'create_item',
            'create_item_permissions_check',
            'delete_item',
            'delete_item_permissions_check',
            'get_item',
            'get_item_permissions_check',
            'get_items',
            'get_items_permissions_check',
            'get_public_batch_schema',
            'get_review',
            'prepare_item_for_database',
            'prepare_item_for_response',
            'prepare_links',
            'prepare_status_response',
            'update_item',
            'update_item_permissions_check',
        ],
        'WC_REST_Report_Reviews_Totals_Controller' => [
            'get_reports',
        ],
        'WC_Widget_Rating_Filter' => [
            'widget',
        ],
        'WC_Widget_Recent_Reviews' => [
            'widget',
        ],
    ],
    'files' => [
        'includes/wc-update-functions.php',
        'templates/loop/rating.php',
        'templates/single-product-reviews.php',
        'templates/single-product/rating.php',
    ],
    'functions' => [
        'woocommerce_wp_checkbox',
        'woocommerce_wp_textarea_input',
    ],
    'hooks' => [
        'before_woocommerce_init',
        'wc_get_template',
        'woocommerce_admin_process_product_object',
        'woocommerce_default_catalog_orderby',
        'woocommerce_disable_compatibility_layer',
        'woocommerce_get_catalog_ordering_args',
        'woocommerce_get_star_rating_html',
        'woocommerce_product_data_panels',
        'woocommerce_product_data_tabs',
        'woocommerce_product_get_rating_html',
        'woocommerce_product_query_meta_query',
        'woocommerce_product_query_tax_query',
        'woocommerce_product_reviews_pending_count',
        'woocommerce_product_tabs',
        'woocommerce_rating_filter_count',
        'woocommerce_rating_filter_link',
        'woocommerce_rest_api_get_rest_namespaces',
        'woocommerce_rest_check_permissions',
        'woocommerce_rest_product_review_trashable',
        'woocommerce_review_order_eligible_items',
        'woocommerce_review_order_submitted',
        'woocommerce_reviews_title',
        'woocommerce_structured_data_product',
        'woocommerce_top_rated_products_widget_args',
        'woocommerce_widget_product_review_item_end',
        'woocommerce_widget_product_review_item_start',
    ],
    'markup' => [
        'commentlist',
        'product_list_widget',
        'review_form_wrapper',
        'wc-admin-app',
        'wc-block-grid__product-rating__stars',
        'wc-layered-nav-rating',
        'wc-tabs',
        'woocommerce-activity-card__actions',
        'woocommerce-message',
        'woocommerce-product-data',
        'woocommerce-product-rating',
        'woocommerce-review-activity-card',
        'woocommerce-review-link',
        'woocommerce-review__verified',
        'woocommerce-Reviews',
        'woocommerce-Reviews-title',
        'woocommerce-verification-required',
        'woocommerce_options_panel',
    ],
    'options' => [
        'woocommerce_default_catalog_orderby',
        'woocommerce_enable_review_rating',
        'woocommerce_enable_reviews',
        'woocommerce_review_rating_required',
        'woocommerce_review_rating_verification_label',
        'woocommerce_review_rating_verification_required',
    ],
    'patterns' => [
        'the _wc_average_rating product meta' => '"_wc_average_rating"',
        'the admin page of the product reviews' => 'MENU_SLUG = "product-reviews"',
        'the callback on comment_post' => 'add_action\( "comment_post", array\( __CLASS__, "add_comment_purchase_verification" \) \)',
        'the callback on comments_open' => 'add_filter\( "comments_open", array\( __CLASS__, "comments_open" \), 10\b',
        'the callback on posts_clauses' => 'add_filter\( "posts_clauses", array\( \$this, "order_by_rating_post_clauses" \) \)',
        'the callback on wp_update_comment_count' => 'add_action\( "wp_update_comment_count", array\( __CLASS__, "(clear_transients|maybe_update_product_average_rating)" \) \)',
        'the comment_id of a submitted order review' => '\$result\[ "comment_id" \]',
        'the custom_order_tables feature' => '"custom_order_tables"',
        'the function wc_update_500_fix_product_review_count' => 'function wc_update_500_fix_product_review_count \(',
        'the hook woocommerce_get_settings_{id}' => '"woocommerce_get_settings_" \. \$this->id',
        'the hook woocommerce_{type}_get_{prop}' => 'apply_filters\( \$this->get_hook_prefix\(\) \. \$prop\b',
        'the id of the Products settings' => '\$this->id = "products"',
        'the id of the review rating required setting' => '"id" => "woocommerce_review_rating_required"',
        'the id of the review rating setting' => '"id" => "woocommerce_enable_review_rating"',
        'the name of the Product Reviews block' => '"name": "woocommerce/product-reviews"',
        'the prefix of woocommerce_{type}_get_{prop}' => '"woocommerce_" \. \$this->object_type \. "_get_"',
        'the price column of the products list' => '\$show_columns\[ "price" \]',
        'the product prop average_rating' => '"average_rating" => 0',
        'the product prop rating_counts' => '"rating_counts" => array\(',
        'the product prop review_count' => '"review_count" => 0',
        'the product_brand taxonomy' => 'register_taxonomy\( "product_brand"',
        'the product_cat taxonomy' => 'register_taxonomy\( "product_cat"',
        'the product_review permission type' => '"woocommerce_rest_check_permissions", \$permission, \$context, \$object_id, "product_review"',
        'the product_visibility taxonomy' => 'register_taxonomy\( "product_visibility"',
        'the rated-1 term' => '"rated-1"',
        'the rating comment meta' => 'add_comment_meta\( \$comment_id, "rating"',
        'the rating_filter key of a tax query' => '"rating_filter" => true',
        'the reviews product tab' => '\$tabs\[ "reviews" \] = array\(',
        'the route /wc-analytics/products/reviews' => 'class ProductReviews extends \\\\WC_REST_Product_Reviews_Controller',
        'the route /wc/store/v1/products' => 'return "/products";',
        'the route /wc/store/v1/products/reviews' => 'return "/products/reviews";',
        'the route base products/reviews' => '\$rest_base = "products/reviews"',
        'the route key product-reviews' => '"product-reviews" => "WC_REST_Product_Reviews_Controller"',
        'the route key reports-reviews-totals' => '"reports-reviews-totals" => "WC_REST_Report_Reviews_Totals_Controller"',
        'the slug of a review total' => '"slug" => "rated_" \. \$i \. "_out_of_5"',
        'the tab class of a product data panel' => '_options <\?php echo esc_attr\( \$key \); \?>_tab ',
        'the verified comment meta' => 'add_comment_meta\( \$comment_id, "verified"',
        'the wc/store/v1 namespace' => '"wc/store/v1"',
    ],
];
