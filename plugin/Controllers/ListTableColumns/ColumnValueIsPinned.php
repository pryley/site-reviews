<?php

namespace GeminiLabs\SiteReviews\Controllers\ListTableColumns;

use GeminiLabs\SiteReviews\Contracts\ColumnValueContract;
use GeminiLabs\SiteReviews\Modules\Html\Builder;
use GeminiLabs\SiteReviews\Review;

class ColumnValueIsPinned implements ColumnValueContract
{
    public function handle(Review $review): string
    {
        $pinned = $review->is_pinned ? 'is-pinned ' : '';
        if (glsr()->can('edit_others_posts')) {
            $pinned .= 'glsr-list-table__pin ';
        }
        return glsr(Builder::class)->i([
            'class' => $pinned.'dashicons dashicons-sticky',
            'data-id' => $review->ID,
        ]);
    }
}
