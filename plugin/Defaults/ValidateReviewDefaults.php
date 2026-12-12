<?php

namespace GeminiLabs\SiteReviews\Defaults;

class ValidateReviewDefaults extends AbstractDefaults
{
    public array $casts = [
        'content' => 'string',
        'email' => 'string',
        'name' => 'string',
        'title' => 'string',
    ];

    protected function defaults(): array
    {
        return [
            'content' => '',
            'email' => '',
            'form_id' => '',
            'ip_address' => '',
            'name' => '',
            'rating' => '0',
            'terms' => '',
            'title' => '',
        ];
    }
}
