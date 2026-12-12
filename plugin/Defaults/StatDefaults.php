<?php

namespace GeminiLabs\SiteReviews\Defaults;

class StatDefaults extends AbstractDefaults
{
    public array $casts = [
        'ID' => 'int',
        'rating_id' => 'int',
    ];

    public array $guarded = [
        'ID',
    ];

    public array $mapped = [
        'continentCode' => 'continent',
        'countryCode' => 'country',
    ];

    public array $sanitize = [
        'city' => 'text',
        'continent' => 'text',
        'country' => 'text',
        'region' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'city' => '',
            'continent' => '',
            'country' => '',
            'ID' => 0,
            'rating_id' => 0,
            'region' => '',
        ];
    }
}
