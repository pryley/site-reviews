<?php

namespace GeminiLabs\SiteReviews\Defaults;

class GatekeeperNoticeDefaults extends AbstractDefaults
{
    public array $sanitize = [
        'error' => 'text',
        'name' => 'text',
        'plugin_uri' => 'url',
        'textdomain' => 'slug',
    ];

    protected function defaults(): array
    {
        return [
            'error' => '',
            'name' => '',
            'plugin_uri' => '',
            'textdomain' => '',
        ];
    }
}
