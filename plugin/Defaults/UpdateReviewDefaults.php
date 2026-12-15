<?php

namespace GeminiLabs\SiteReviews\Defaults;

/**
 * Restricts the values of a review post update.
 */
class UpdateReviewDefaults extends AbstractDefaults
{
    public array $casts = [
        'status' => 'string',
    ];

    public array $enums = [
        'status' => ['pending', 'publish'],
    ];

    public array $sanitize = [
        'author_id' => 'user-id',
        'content' => 'text-plain:multiline',
        'date' => 'date',
        'date_gmt' => 'date',
        'title' => 'text-plain',
    ];

    protected function defaults(): array
    {
        return [
            'author_id' => 0,
            'content' => '',
            'date' => '',
            'date_gmt' => '',
            'status' => '',
            'title' => '',
        ];
    }

    protected function normalize(array $values = []): array
    {
        if (isset($values['is_approved'])) {
            $values['status'] = wp_validate_boolean($values['is_approved']) ? 'publish' : 'pending';
        } else {
            $values['status'] = '';
        }
        return $values;
    }
}
