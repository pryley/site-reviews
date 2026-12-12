<?php

namespace GeminiLabs\SiteReviews\Defaults;

/**
 * This is only used when updating the Review Post.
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
        'content' => 'text-plain:multiline',
        'date' => 'date',
        'date_gmt' => 'date',
        'title' => 'text-plain',
    ];

    protected function defaults(): array
    {
        return [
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
