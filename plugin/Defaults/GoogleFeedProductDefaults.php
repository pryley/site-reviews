<?php

namespace GeminiLabs\SiteReviews\Defaults;

class GoogleFeedProductDefaults extends AbstractDefaults
{
    public array $sanitize = [
        'brands' => 'array-string',
        'gtins' => 'array-string',
        'name' => 'text',
        'skus' => 'array-string',
        'url' => 'url',
    ];

    protected function defaults(): array
    {
        return [
            'brands' => [],
            'gtins' => [],
            'name' => '',
            'skus' => [],
            'url' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        foreach (['brands', 'gtins', 'skus'] as $key) {
            $values[$key] = array_values(array_unique(array_filter($values[$key], 'strlen')));
        }
        // keep a GTIN of 8, 12, 13 or 14 digits
        $values['gtins'] = array_values(preg_grep('/^(\d{8}|\d{12,14})$/', $values['gtins']) ?: []);
        return $values;
    }
}
