<?php

namespace GeminiLabs\SiteReviews\Integrations\Elementor\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class QueryAjaxDefaults extends AbstractDefaults
{
    public array $casts = [
        'post_id' => 'int',
    ];

    public array $mapped = [
        'editor_post_id' => 'post_id',
        'id' => 'include',
    ];

    public array $sanitize = [
        'include' => 'text',
        'option' => 'name',
        'search' => 'text',
        'shortcode' => 'name',
    ];

    protected function defaults(): array
    {
        return [
            'include' => '',
            'option' => '',
            'post_id' => '',
            'search' => '',
            'shortcode' => '',
        ];
    }
}
