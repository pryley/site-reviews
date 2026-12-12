<?php

namespace GeminiLabs\SiteReviews\Defaults;

class DashboardDataDefaults extends AbstractDefaults
{
    public array $casts = [
        'value' => 'int',
    ];

    public array $sanitize = [
        'dashicon' => 'attr-class',
        'label' => 'text',
        'url' => 'url',
    ];

    protected function defaults(): array
    {
        return [
            'dashicon' => '',
            'label' => '',
            'url' => '',
            'value' => 0,
        ];
    }
}
