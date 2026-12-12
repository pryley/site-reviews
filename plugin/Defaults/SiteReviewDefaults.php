<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Helpers\Cast;

class SiteReviewDefaults extends AbstractDefaults
{
    public array $casts = [
        'debug' => 'bool',
        'post_id' => 'int',
    ];

    public array $mapped = [
        'className' => 'class',
    ];

    public array $sanitize = [
        'class' => 'attr-class',
        'hide' => 'array-string',
        'id' => 'id-unique',
    ];

    protected function defaults(): array
    {
        return [
            'class' => '',
            'debug' => false,
            'hide' => [],
            'id' => '',
            'post_id' => 0,
        ];
    }

    protected function normalize(array $args = []): array
    {
        if (empty($args['post_id'])) {
            $postIds = get_posts([
                'fields' => 'ids',
                'post_status' => 'publish',
                'post_type' => glsr()->post_type,
                'posts_per_page' => 1,
            ]);
            $args['post_id'] = Cast::toInt(array_shift($postIds));
        }
        return $args;
    }
}
