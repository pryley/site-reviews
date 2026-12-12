<?php

namespace GeminiLabs\SiteReviews\Defaults;

class FeatureDefaults extends AbstractDefaults
{
    public array $casts = [
        'premium' => 'bool',
    ];

    public array $sanitize = [
        'feature' => 'text-plain',
        'tooltip' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'feature' => '',
            'premium' => false,
            'tooltip' => '',
        ];
    }
}
