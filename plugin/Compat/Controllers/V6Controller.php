<?php

namespace GeminiLabs\SiteReviews\Compat\Controllers;

use GeminiLabs\SiteReviews\Commands\Review\UpdateReview;
use GeminiLabs\SiteReviews\Controllers\AbstractController;
use GeminiLabs\SiteReviews\Review;

class V6Controller extends AbstractController
{
    /**
     * @return mixed
     *
     * @filter site-reviews/rest-api/reviews/schema/properties
     */
    public function filterRestApiReviewsProperties(array $properties)
    {
        return apply_filters_deprecated('site-reviews/rest-api/reviews/properties',
            [$properties],
            '6.5.0',
            'site-reviews/rest-api/reviews/schema/properties'
        );
    }

    /**
     * @return mixed
     *
     * @filter site-reviews/rest-api/summary/schema/properties
     */
    public function filterRestApiSummaryProperties(array $properties)
    {
        return apply_filters_deprecated('site-reviews/rest-api/summary/properties',
            [$properties],
            '6.5.0',
            'site-reviews/rest-api/summary/schema/properties'
        );
    }

    /**
     * @return mixed
     *
     * @filter site-reviews/slack/notification
     */
    public function filterSlackCompose(array $notification)
    {
        return apply_filters_deprecated('site-reviews/slack/compose',
            [$notification],
            '6.9.0',
            'site-reviews/slack/notification'
        );
    }

    /**
     * @action site-reviews/review/updated
     */
    public function reviewSaved(Review $review, UpdateReview $command): void
    {
        do_action_deprecated('site-reviews/review/saved',
            [$review, $command->toArray()],
            '6.7.0',
            'site-reviews/review/updated'
        );
    }
}
