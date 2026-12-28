<?php

namespace GeminiLabs\SiteReviews\Defaults;

class RatingDefaults extends AbstractDefaults
{
    public array $casts = [
        'ID' => 'int',
        'is_approved' => 'bool',
        'is_pinned' => 'bool',
        'is_verified' => 'bool',
        'review_id' => 'int',
        'terms' => 'bool',
    ];

    public array $guarded = [
        'ID',
        'is_approved',
        'review_id',
        'score',
    ];

    public array $sanitize = [
        'avatar' => 'url',
        'email' => 'email',
        'ip_address' => 'ip-address',
        'name' => 'user-name',
        'rating' => 'rating',
        'score' => 'min:0',
        'type' => 'slug',
        'url' => 'url',
    ];

    protected function defaults(): array
    {
        return [
            'avatar' => '',
            'email' => '',
            'ID' => '',
            'ip_address' => '',
            'is_approved' => false,
            'is_pinned' => false,
            'is_verified' => false,
            'name' => '',
            'rating' => '',
            'review_id' => '',
            'score' => '',
            'terms' => true,
            'type' => '',
            'url' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        if ('local' === ($values['type'] ?? '')) {
            $values['url'] = '';
        }
        return $values;
    }
}
