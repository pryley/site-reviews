<?php

namespace GeminiLabs\SiteReviews\Defaults;

class PointerDefaults extends AbstractDefaults
{
    public array $casts = [
        'position' => 'array',
    ];

    public array $sanitize = [
        'content' => 'text',
        'id' => 'attr',
        'screen' => 'attr',
        'target' => 'attr',
        'title' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'content' => '',
            'id' => '',
            'position' => [
                'edge' => 'right',
                'align' => 'middle',
            ],
            'screen' => glsr()->post_type,
            'target' => '',
            'title' => '',
        ];
    }
}
