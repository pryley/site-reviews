<?php

namespace GeminiLabs\SiteReviews\Integrations\Breakdance\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ControlDefaults extends AbstractDefaults
{
    public array $casts = [
        'enableHover' => 'bool',
        'enableMediaQueries' => 'bool',
    ];

    public array $sanitize = [
        'children' => 'array-consolidate',
        'keywords' => 'array-consolidate',
        'label' => 'text',
        'options' => 'array-consolidate',
        'slug' => 'slug',
    ];

    protected function defaults(): array
    {
        return [
            'children' => [],
            'enableHover' => false,
            'enableMediaQueries' => false,
            'keywords' => [],
            'label' => '',
            'options' => [],
            'slug' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        if (empty($values['label'])) {
            $values['label'] = ucwords(str_replace(['-', '_'], ' ', $values['slug']));
        }
        return $values;
    }
}
