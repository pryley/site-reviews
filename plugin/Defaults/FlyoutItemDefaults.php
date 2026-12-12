<?php

namespace GeminiLabs\SiteReviews\Defaults;

class FlyoutItemDefaults extends AbstractDefaults
{
    public array $sanitize = [
        'class' => 'attr-class',
        'icon' => 'attr-class',
        'title' => 'text',
        'url' => 'url',
    ];

    protected function defaults(): array
    {
        return [
            'class' => '',
            'icon' => '',
            'title' => '',
            'url' => '',
        ];
    }
}
