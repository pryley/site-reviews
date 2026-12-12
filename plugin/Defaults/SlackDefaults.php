<?php

namespace GeminiLabs\SiteReviews\Defaults;

class SlackDefaults extends AbstractDefaults
{
    public array $casts = [
        'assigned_links' => 'string',
        'header' => 'string',
    ];

    protected function defaults(): array
    {
        return [
            'assigned_links' => '',
            'header' => '',
        ];
    }
}
