<?php

namespace GeminiLabs\SiteReviews\Defaults;

class SiteReviewsSummaryDefaults extends AbstractDefaults
{
    public array $casts = [
        'debug' => 'bool',
        'schema' => 'bool',
        'terms' => 'string',
        'verified' => 'string',
    ];

    public array $enums = [
        'terms' => ['0', 'false', '1', 'true'],
        'verified' => ['0', 'false', '1', 'true'],
    ];

    public array $guarded = [
        'labels', 'text',
    ];

    public array $mapped = [
        'className' => 'class',
    ];

    public array $sanitize = [
        'author' => 'user-id',
        'class' => 'attr-class',
        'hide' => 'array-string',
        'id' => 'id-unique',
        'labels' => 'text-plain',
        'rating' => 'rating',
        'rating_field' => 'name',
        'text' => 'text-html:a',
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
            'debug' => false,
            'hide' => '',
            'id' => '',
            'labels' => '',
            'rating' => 1,
            'rating_field' => 'rating', // used for custom rating fields
            'schema' => false,
            'terms' => '',
            'text' => '',
            'type' => '',
            'verified' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        $values['rating'] = max(1, $values['rating']);
        return $values;
    }
}
