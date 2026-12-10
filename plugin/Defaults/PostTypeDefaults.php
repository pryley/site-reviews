<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Controllers\Api\Version1\RestReviewController;
use GeminiLabs\SiteReviews\Helpers\Svg;

class PostTypeDefaults extends AbstractDefaults
{
    protected function defaults(): array
    {
        return [
            'capabilities' => [
                'create_posts' => sprintf('create_%ss', glsr()->post_type),
                'respond_to_posts' => sprintf('respond_to_%ss', glsr()->post_type),
                'respond_to_others_posts' => sprintf('respond_to_others_%ss', glsr()->post_type),
            ],
            'capability_type' => glsr()->post_type,
            'exclude_from_search' => true,
            'has_archive' => false,
            'hierarchical' => false,
            'labels' => [],
            'menu_icon' => 'site-reviews/menu-icon',
            'menu_position' => 25,
            'map_meta_cap' => true,
            'public' => false,
            'query_var' => true,
            'rest_base' => 'reviews',
            'rest_controller_class' => RestReviewController::class,
            'rest_namespace' => glsr()->id.'/v1',
            'rewrite' => ['with_front' => false],
            'show_in_menu' => true,
            'show_in_rest' => true,
            'show_ui' => true,
            'supports' => ['author', 'title', 'editor', 'revisions'],
            'taxonomies' => [],
        ];
    }

    /**
     * Finalize provided values, this always runs last.
     */
    protected function finalize(array $values = []): array
    {
        if (!function_exists('wp_is_valid_icon_name')) { // @compat WP v7.1
            $values['menu_icon'] = Svg::encoded('assets/images/menu-icon.svg', [
                'fill' => 'rgba(240,246,252,.6)',
            ]);
        }
        return $values;
    }
}
