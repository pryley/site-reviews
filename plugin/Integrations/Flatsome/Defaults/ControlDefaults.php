<?php

namespace GeminiLabs\SiteReviews\Integrations\Flatsome\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ControlDefaults extends AbstractDefaults
{
    public array $casts = [
        'full_width' => 'bool',
    ];

    public array $mapped = [
        'label' => 'heading',
    ];

    public array $sanitize = [
        'description' => 'text', // Flatsome does not support HTML in descriptions
        'group' => 'text', // Support passing a title instead of a slug
        'type' => 'slug',
    ];

    protected function defaults(): array
    {
        return [
            'description' => '',
            'full_width' => true,
            'group' => 'general',
            'label' => '',
            'type' => 'text',
        ];
    }
}
