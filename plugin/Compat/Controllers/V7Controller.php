<?php

namespace GeminiLabs\SiteReviews\Compat\Controllers;

use GeminiLabs\SiteReviews\Controllers\AbstractController;
use GeminiLabs\SiteReviews\Modules\Html\Form;
use GeminiLabs\Vectorface\Whip\Whip;

class V7Controller extends AbstractController
{
    /**
     * @return mixed
     *
     * @filter site-reviews/review-form/fields/all
     */
    public function filterReviewFormFieldsNormalized(array $fields, Form $form)
    {
        return apply_filters_deprecated('site-reviews/review-form/fields/normalized',
            [$fields, $form],
            '7.0',
            'site-reviews/review-form/fields/all'
        );
    }

    /**
     * @filter site-reviews/whip/whitelist
     */
    public function filterWhipWhitelist(array $whitelist): array
    {
        $message = 'Use the Configure IP Address Detection tool to select the proxy HTTP header and enter its trusted proxies.';
        apply_filters_deprecated('site-reviews/whip/methods', [Whip::ALL_METHODS], '7.0.6', '', $message);
        apply_filters_deprecated('site-reviews/whip/whitelist/cloudflare', [false], '7.0.6', '', $message);
        return $whitelist;
    }
}
