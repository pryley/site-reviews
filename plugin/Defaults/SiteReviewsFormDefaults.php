<?php

namespace GeminiLabs\SiteReviews\Defaults;

class SiteReviewsFormDefaults extends AbstractDefaults
{
    public array $casts = [
        'debug' => 'bool',
    ];

    public array $guarded = [
        'description',
    ];

    public array $mapped = [
        'className' => 'class',
    ];

    public array $sanitize = [
        'class' => 'attr-class',
        'description' => 'text',
        'hide' => 'array-string',
        'id' => 'id-unique',
        'reviews_id' => 'id',
        'summary_id' => 'id',
    ];

    protected function defaults(): array
    {
        return [
            'assigned_posts' => '',
            'assigned_terms' => '',
            'assigned_users' => '',
            'class' => '',
            'debug' => false,
            'description' => '',
            'form_id' => '',
            'hide' => '',
            'id' => '',
            'reviews_id' => '',
            'summary_id' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        $values['form_id'] = $values['id']; // used for the validation session key and to generate the honeypot hash
        return $values;
    }
}
