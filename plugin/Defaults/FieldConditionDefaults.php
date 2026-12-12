<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Contracts\PluginContract;
use GeminiLabs\SiteReviews\Defaults\AbstractDefaults as Defaults;

class FieldConditionDefaults extends Defaults
{
    public array $enums = [
        'operator' => [
            'contains', 'equals', 'greater', 'less', 'not',
        ],
    ];

    public array $mapped = [
        'field' => 'name',
    ];

    public array $sanitize = [
        'name' => 'attr',
        'operator' => 'attr',
        'value' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'name' => '',
            'operator' => '',
            'value' => '',
        ];
    }
}
