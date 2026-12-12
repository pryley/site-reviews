<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Helpers\Arr;

class ShortcodeApiFetchDefaults extends AbstractDefaults
{
    public array $casts = [
        'include' => 'array',
        'per_page' => 'int',
    ];

    public array $sanitize = [
        'include' => 'array-int',
        'option' => 'name',
        'placeholder' => 'text',
        'search' => 'text',
        'shortcode' => 'name',
    ];

    protected function defaults(): array
    {
        return [
            'include' => '',
            'option' => '',
            'per_page' => 50,
            'placeholder' => '',
            'search' => '',
            'shortcode' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        if (is_numeric($values['search'])) {
            $values['include'][] = (int) $values['search'];
            $values['include'] = Arr::uniqueInt($values['include']);
        }
        return $values;
    }
}
