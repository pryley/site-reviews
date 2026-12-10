<?php

namespace GeminiLabs\SiteReviews\Shortcodes;

use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Modules\Html\ReviewsHtml;
use GeminiLabs\SiteReviews\Reviews;

class SiteReviewShortcode extends AbstractShortcode
{
    public function buildTemplate(): string
    {
        $review = glsr(ReviewManager::class)->get($this->args['post_id']);
        $this->debug(compact('review'));
        if (!$review->isValid()) {
            return '';
        }
        $reviews = new Reviews([$review], 1, $this->args);
        glsr()->action('get/reviews', $reviews, $this->args);
        $html = new ReviewsHtml($reviews);
        return (string) $html;
    }

    public function description(): string
    {
        return esc_html_x('Display a single review', 'admin-text', 'site-reviews');
    }

    public function enqueue(): void
    {
        wp_enqueue_style('site-reviews-review-style');
    }

    public function modules(): array
    {
        return ['reviews'];
    }

    public function name(): string
    {
        return esc_html_x('Single Review', 'admin-text', 'site-reviews');
    }

    public function stylesheets(): array
    {
        return ['flags', 'review', 'star-rating'];
    }

    protected function config(): array
    {
        return [ // order is intentional
            'post_id' => [
                'label' => esc_attr_x('Review Post ID', 'admin-text', 'site-reviews'),
                'description' => esc_html_x('Select the review you want to display.', 'admin-text', 'site-reviews'),
                'group' => 'general',
                'placeholder' => esc_html_x('Select a review...', 'admin-text', 'site-reviews'),
                'type' => 'select',
            ],
            'hide' => [
                'group' => 'hide',
                'options' => $this->options('hide'),
                'type' => 'checkbox',
            ],
            'id' => [
                'description' => esc_html_x('This should be a unique value.', 'admin-text', 'site-reviews'),
                'group' => 'advanced',
                'label' => esc_html_x('Custom ID', 'admin-text', 'site-reviews'),
                'type' => 'text',
            ],
            'class' => [
                'description' => esc_html_x('Separate multiple classes with spaces.', 'admin-text', 'site-reviews'),
                'group' => 'advanced',
                'label' => esc_html_x('Additional CSS classes', 'admin-text', 'site-reviews'),
                'type' => 'text',
            ],
        ];
    }

    protected function hideOptions(): array
    {
        return [ // order is intentional
            'title' => _x('Hide the title', 'admin-text', 'site-reviews'),
            'rating' => _x('Hide the rating', 'admin-text', 'site-reviews'),
            'date' => _x('Hide the date', 'admin-text', 'site-reviews'),
            'assigned_links' => _x('Hide the assigned links (if shown)', 'admin-text', 'site-reviews'),
            'content' => _x('Hide the content', 'admin-text', 'site-reviews'),
            'avatar' => _x('Hide the avatar (if shown)', 'admin-text', 'site-reviews'),
            'author' => _x('Hide the author', 'admin-text', 'site-reviews'),
            'verified' => _x('Hide the verified badge', 'admin-text', 'site-reviews'),
            'response' => _x('Hide the response', 'admin-text', 'site-reviews'),
        ];
    }
}
