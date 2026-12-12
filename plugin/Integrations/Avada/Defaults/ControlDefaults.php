<?php

namespace GeminiLabs\SiteReviews\Integrations\Avada\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ControlDefaults extends AbstractDefaults
{
    public array $enums = [
        'group' => [
            'design', 'general',
        ],
    ];

    public array $mapped = [
        'label' => 'heading',
        'name' => 'param_name',
    ];

    protected function defaults(): array
    {
        return [
            'group' => 'general',
            'label' => '',
            'type' => 'textfield',
        ];
    }

    protected function finalize(array $values = []): array
    {
        $groups = [
            'advanced' => esc_html_x('Advanced', 'admin-text', 'site-reviews'),
            'design' => esc_html_x('Design', 'admin-text', 'site-reviews'),
            'general' => esc_html_x('General', 'admin-text', 'site-reviews'),
        ];
        $group = $groups[$values['group']] ?? ucfirst($values['group']);
        $values['group'] = $group;
        return $values;
    }
}
