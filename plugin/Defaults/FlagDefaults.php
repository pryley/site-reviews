<?php

namespace GeminiLabs\SiteReviews\Defaults;

class FlagDefaults extends AbstractDefaults
{
    public array $casts = [
        'data-border' => 'bool',
        'data-radius' => 'bool',
    ];

    public array $enums = [
        'data-gradient' => [
            '', 'circular', 'diagonal', 'linear',
        ],
        'data-shape' => [
            '', 'circle', 'rectangle', 'square',
        ],
    ];

    public array $sanitize = [
        'data-gradient' => 'attr',
        'data-shape' => 'attr',
    ];

    protected function defaults(): array
    {
        return [
            'data-border' => true,
            'data-gradient' => 'linear',
            'data-radius' => true,
            'data-shape' => '',
        ];
    }
}
