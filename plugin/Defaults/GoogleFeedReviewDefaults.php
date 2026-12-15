<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Modules\Rating;

class GoogleFeedReviewDefaults extends AbstractDefaults
{
    public array $casts = [
        'is_anonymous' => 'bool',
        'rating' => 'int',
        'rating_max' => 'int',
    ];

    public array $sanitize = [
        'content' => 'text-plain:multiline',
        'review_id' => 'text',
        'reviewer_images' => 'array-string',
        'reviewer_name' => 'text',
        'timestamp' => 'text',
        'title' => 'text-plain',
        'url' => 'url',
    ];

    protected function defaults(): array
    {
        return [
            'content' => '',
            'is_anonymous' => false,
            'is_verified_purchase' => null, // null leaves it out of the file
            'rating' => 0,
            'rating_max' => Rating::max(),
            'review_id' => '',
            'reviewer_images' => [],
            'reviewer_name' => '',
            'timestamp' => '',
            'title' => '',
            'url' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        if (null !== $values['is_verified_purchase']) {
            $values['is_verified_purchase'] = (bool) $values['is_verified_purchase'];
        }
        $values['reviewer_images'] = array_values(array_filter(array_map('esc_url_raw', $values['reviewer_images'])));
        return $values;
    }
}
