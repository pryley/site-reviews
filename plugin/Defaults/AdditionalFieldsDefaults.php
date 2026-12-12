<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Helpers\Arr;

class AdditionalFieldsDefaults extends AbstractDefaults
{
    public array $casts = [
        'verified' => 'bool',
        'verified_requested' => 'bool',
    ];

    public array $sanitize = [
        'geolocation' => 'array-consolidate',
        'response' => 'text-html:a',
        'response_by' => 'user-id',
        'verified_on' => 'timestamp',
    ];

    protected function defaults(): array
    {
        return [
            'geolocation' => '',
            'response' => '',
            'response_by' => '', // ID of User who wrote the review response
            'verified' => '', // WooCommerce's meta key for a verified owner
            'verified_on' => '', // timestamp of when review was verified
            'verified_requested' => '',
        ];
    }
}
