<?php

namespace GeminiLabs\SiteReviews\Controllers;

use GeminiLabs\SiteReviews\Defaults\FlyoutItemDefaults;
use GeminiLabs\SiteReviews\Licensing\License;

class FlyoutController extends AbstractController
{
    /**
     * @action admin_footer
     */
    public function renderFlyout(): void
    {
        $screen = glsr_current_screen();
        if ('post' === $screen->base) {
            return;
        }
        if (!str_starts_with($screen->post_type, glsr()->post_type)) {
            return;
        }
        if (!glsr()->filterBool('flyoutmenu/enabled', true)) {
            return;
        }
        glsr()->render('views/partials/flyoutmenu', [
            'items' => $this->menuItems(),
        ]);
    }

    protected function menuItems(): array
    {
        $items = [
            [
                'class' => 'glsr-flyout__premium',
                'icon' => 'dashicons-star-filled',
                'title' => _x('Upgrade to Premium', 'admin-text', 'site-reviews'),
                'url' => glsr_premium_url('site-reviews-premium'),
            ],
            [
                'icon' => 'dashicons-wordpress-alt',
                'title' => _x('Ask for Help', 'admin-text', 'site-reviews'),
                'url' => 'https://wordpress.org/support/plugin/site-reviews/',
            ],
            [
                'icon' => 'dashicons-youtube',
                'title' => _x('Watch the Tutorial', 'admin-text', 'site-reviews'),
                'url' => 'https://youtu.be/H5HdMCXvuq8',
            ],
            [
                'icon' => 'dashicons-editor-help',
                'title' => _x('Read the Documentation', 'admin-text', 'site-reviews'),
                'url' => glsr_admin_url('documentation'),
            ],
            [
                'icon' => 'dashicons-book',
                'title' => _x('Read a Quick Guide to Site Reviews', 'admin-text', 'site-reviews'),
                'url' => glsr_admin_url('welcome'),
            ],
            [
                'class' => 'glsr-flyout__write-review',
                'icon' => 'dashicons-testimonial',
                'title' => _x('Rate Site Reviews ★★★★★ on Wordpress', 'admin-text', 'site-reviews'),
                'url' => 'https://wordpress.org/support/plugin/site-reviews/reviews/#new-post',
            ],
        ];
        if (glsr(License::class)->isPremium()) {
            array_shift($items);
        }
        $items = glsr()->filterArray('flyoutmenu/items', $items);
        array_walk($items, function (&$item) {
            $item = glsr(FlyoutItemDefaults::class)->restrict($item);
        });
        return $items;
    }
}
