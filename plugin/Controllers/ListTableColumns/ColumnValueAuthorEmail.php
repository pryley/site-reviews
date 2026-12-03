<?php

namespace GeminiLabs\SiteReviews\Controllers\ListTableColumns;

use GeminiLabs\SiteReviews\Contracts\ColumnValueContract;
use GeminiLabs\SiteReviews\Review;

class ColumnValueAuthorEmail implements ColumnValueContract
{
    public function handle(Review $review): string
    {
        return glsr()->can('edit_post', $review->ID) ? esc_html($review->email) : '';
    }
}
