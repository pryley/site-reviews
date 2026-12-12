<?php

namespace GeminiLabs\SiteReviews\Defaults;

class CaptchaConfigDefaults extends AbstractDefaults
{
    public array $casts = [
        'urls' => 'array',
    ];

    public array $sanitize = [
        'badge' => 'text',
        'captcha_type' => 'text',
        'class' => 'attr-class',
        'language' => 'text',
        'sitekey' => 'text',
        'size' => 'text',
        'theme' => 'text',
        'token_field' => 'text',
        'type' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'badge' => '',
            'captcha_type' => '',
            'class' => '',
            'language' => 'en',
            'sitekey' => '',
            'size' => '',
            'theme' => '',
            'token_field' => '',
            'type' => '',
            'urls' => [],
        ];
    }
}
