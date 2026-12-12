<?php

namespace GeminiLabs\SiteReviews\Defaults;

class AddonDefaults extends AbstractDefaults
{
    public array $casts = [
        'beta' => 'bool',
    ];

    public array $sanitize = [
        'description' => 'text',
        'id' => 'id',
        'link_text' => 'text',
        'plugin' => 'text',
        'slug' => 'slug',
        'style' => 'attr-style',
        'title' => 'text',
        'url' => 'url',
    ];

    protected function defaults(): array
    {
        return [
            'beta' => false,
            'description' => '',
            'id' => '',
            'link_text' => '',
            'plugin' => '',
            'slug' => '',
            'style' => '',
            'title' => '',
            'url' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        if (!empty($values['link_text'])) {
            return $values;
        }
        if (true === $values['beta']) {
            $values['link_text'] = _x('Premium members only', 'admin-text', 'site-reviews');
            $values['title'] = sprintf('%s (%s)', $values['title'], _x('beta', 'admin-text', 'site-reviews'));
        } else {
            $values['link_text'] = _x('View addon', 'admin-text', 'site-reviews');
        }
        return $values;
    }
}
