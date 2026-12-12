<?php

namespace GeminiLabs\SiteReviews\Defaults;

class VideoDefaults extends AbstractDefaults
{
    public array $sanitize = [
        'duration' => 'regex:/[^\d\:]/',
        'id' => 'regex:/[^\w\-]/',
        'title' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'duration' => '',
            'id' => '',
            'title' => '',
        ];
    }
}
