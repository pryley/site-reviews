<?php

namespace GeminiLabs\SiteReviews\Controllers\ListTableColumns;

use GeminiLabs\SiteReviews\Contracts\ColumnValueContract;
use GeminiLabs\SiteReviews\Modules\Html\Builder;
use GeminiLabs\SiteReviews\Review;

class ColumnValueIsVerified implements ColumnValueContract
{
    public function handle(Review $review): string
    {
        $classes = $review->is_verified ? 'is-verified ' : '';
        if (glsr()->can('edit_others_posts') && glsr()->filterBool('verification/enabled', false)) {
            $classes .= 'glsr-list-table__verify ';
        }
        return glsr(Builder::class)->i([
            'class' => $classes.'dashicons dashicons-yes-alt',
            'data-id' => $review->ID,
        ]);
    }
}
