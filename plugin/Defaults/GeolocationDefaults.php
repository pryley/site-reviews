<?php

namespace GeminiLabs\SiteReviews\Defaults;

class GeolocationDefaults extends AbstractDefaults
{
    public array $enums = [
        'status' => [
            'fail', 'success',
        ],
    ];

    public array $guarded = [
        'message', 'query', 'status',
    ];

    public array $mapped = [
        'continentCode' => 'continent',
        'countryCode' => 'country',
    ];

    public array $sanitize = [
        'city' => 'text',
        'continent' => 'text',
        'country' => 'text',
        'isp' => 'text',
        'message' => 'text',
        'query' => 'text',
        'region' => 'text',
        'status' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'city' => '',
            'continent' => '',
            'country' => '',
            'isp' => '',
            'message' => '', // included only when status is fail
            'query' => '', // the submitted IP address
            'region' => '',
            'status' => 'fail',
        ];
    }
}
