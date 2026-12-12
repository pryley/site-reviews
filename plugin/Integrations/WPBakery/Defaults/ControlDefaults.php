<?php

namespace GeminiLabs\SiteReviews\Integrations\WPBakery\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ControlDefaults extends AbstractDefaults
{
    public array $enums = [
        'group' => [
            'advanced', 'design', 'general',
        ],
    ];

    public array $mapped = [
        'default' => 'std',
        'label' => 'heading',
        'name' => 'param_name',
    ];

    protected function defaults(): array
    {
        return [
            'group' => 'general',
            'heading' => '',
            'param_name' => '',
            'std' => '',
            'type' => 'textfield',
        ];
    }
}
