<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Modules\Rating;

class SiteReviewsDefaults extends AbstractDefaults
{
    public array $casts = [
        'debug' => 'bool',
        'pagination' => 'string',
        'schema' => 'bool',
        'terms' => 'string',
        'verified' => 'string',
    ];

    public array $enums = [
        'pagination' => ['ajax', 'loadmore', '1', 'true'],
        'terms' => ['0', 'false', '1', 'true'],
        'verified' => ['0', 'false', '1', 'true'],
    ];

    public array $guarded = [
        'fallback',
    ];

    public array $mapped = [
        'className' => 'class',
        'per_page' => 'display',
    ];

    public array $sanitize = [
        'author' => 'user-id',
        'class' => 'attr-class',
        'display' => 'min:1',
        'fallback' => 'text-html:a,br',
        'hide' => 'array-string',
        'id' => 'id-unique',
        'offset' => 'min:0',
        'page' => 'min:1',
        'rating' => 'rating',
        'rating_field' => 'name',
        'type' => 'slug',
    ];

    protected function defaults(): array
    {
        return [
            'assigned_posts' => '',
            'assigned_terms' => '',
            'assigned_users' => '',
            'author' => 0,
            'class' => '',
            'display' => 5,
            'debug' => false,
            'fallback' => '',
            'hide' => [],
            'id' => '',
            'offset' => 0,
            'page' => 1,
            'pagination' => '',
            'rating' => Rating::min(),
            'rating_field' => 'rating', // used for custom rating fields
            'schema' => false,
            'terms' => '',
            'type' => '',
            'verified' => '',
        ];
    }
}
