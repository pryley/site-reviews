<?php

namespace GeminiLabs\SiteReviews\Defaults;

class ToggleVerifiedDefaults extends AbstractDefaults
{
    public array $casts = [
        'post_id' => 'int',
        'verified' => 'int',
    ];

    protected function defaults(): array
    {
        return [
            'post_id' => 0,
            'verified' => -1,
        ];
    }
}
