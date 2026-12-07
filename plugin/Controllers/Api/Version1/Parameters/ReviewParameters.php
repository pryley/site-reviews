<?php

namespace GeminiLabs\SiteReviews\Controllers\Api\Version1\Parameters;

use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Rating;

class ReviewParameters
{
    public function parameters(array $context)
    {
        $parameters = [
            'after' => [
                'description' => _x('Limit result set to reviews published after a given ISO8601 compliant date.', 'admin-text', 'site-reviews'),
                'format' => 'date-time',
                'maxLength' => Limits::DATE,
                'type' => 'string',
            ],
            'assigned_posts' => [
                'default' => [],
                'description' => _x('Limit result set to reviews assigned to specific posts of any public post type.', 'admin-text', 'site-reviews'),
                'items' => [
                    'maxLength' => Limits::SLUG,
                    'type' => ['integer', 'string'],
                ],
                'maxItems' => Limits::ITEMS,
                'type' => 'array',
            ],
            'assigned_terms' => [
                'default' => [],
                /* translators: %s: taxonomy name */
                'description' => sprintf(_x('Limit result set to reviews assigned to specific terms in the %s taxonomy.', 'admin-text', 'site-reviews'), glsr()->taxonomy),
                'items' => [
                    'maxLength' => Limits::SLUG,
                    'type' => ['integer', 'string'],
                ],
                'maxItems' => Limits::ITEMS,
                'type' => 'array',
            ],
            'assigned_users' => [
                'default' => [],
                'description' => _x('Limit result set to reviews assigned to specific users.', 'admin-text', 'site-reviews'),
                'items' => [
                    'maxLength' => Limits::SLUG,
                    'type' => ['integer', 'string'],
                ],
                'maxItems' => Limits::ITEMS,
                'type' => 'array',
            ],
            'before' => [
                'description' => _x('Limit result set to reviews published before a given ISO8601 compliant date.', 'admin-text', 'site-reviews'),
                'format' => 'date-time',
                'maxLength' => Limits::DATE,
                'type' => 'string',
            ],
            'date' => [
                'description' => _x('Limit result set to reviews published on a given ISO8601 compliant date.', 'admin-text', 'site-reviews'),
                'format' => 'date-time',
                'maxLength' => Limits::DATE,
                'type' => 'string',
            ],
            'email' => [
                'description' => _x('Limit result set to reviews containing a given email address.', 'admin-text', 'site-reviews'),
                'format' => 'email',
                'maxLength' => Limits::EMAIL,
                'type' => 'string',
            ],
            'exclude' => [
                'default' => [],
                'description' => _x('Ensure result set excludes specific review IDs.', 'admin-text', 'site-reviews'),
                'items' => ['type' => 'integer'],
                'maxItems' => Limits::ITEMS,
                'type' => 'array',
            ],
            'include' => [
                'default' => [],
                'description' => _x('Limit result set to specific review IDs.', 'admin-text', 'site-reviews'),
                'items' => ['type' => 'integer'],
                'maxItems' => Limits::ITEMS,
                'type' => 'array',
            ],
            'ip_address' => [
                'description' => _x('Limit result set to reviews submitted from a given IP address.', 'admin-text', 'site-reviews'),
                'format' => 'ip',
                'maxLength' => Limits::IP,
                'type' => 'string',
            ],
            'offset' => [
                'description' => _x('Offset the result set by a specific number of items.', 'admin-text', 'site-reviews'),
                'type' => 'integer',
            ],
            'order' => [
                'default' => 'desc',
                'description' => _x('Order sort attribute ascending or descending.', 'admin-text', 'site-reviews'),
                'enum' => ['asc', 'desc'],
                'type' => 'string',
            ],
            'orderby' => [
                'default' => 'date',
                'description' => _x('Sort collection by object attribute.', 'admin-text', 'site-reviews'),
                'enum' => ['author', 'comment_count', 'date', 'date_gmt', 'id', 'menu_order', 'none', 'random', 'rating'],
                'type' => 'string',
            ],
            'page' => [
                'default' => 1,
                'description' => _x('Current page of the collection.', 'admin-text', 'site-reviews'),
                'minimum' => 1,
                'sanitize_callback' => 'absint',
                'type' => 'integer',
            ],
            'per_page' => [
                'default' => 10,
                'description' => _x('Maximum number of items to be returned in result set.', 'admin-text', 'site-reviews'),
                'maximum' => 100,
                'minimum' => 1,
                'sanitize_callback' => 'absint',
                'type' => 'integer',
            ],
            // Not using Rating::max() or Rating::min() here due to WooCommerce preloading
            // REST API routes in the update iframe footer which triggers a race condition.
            'rating' => [
                'description' => _x('Limit result set to reviews containing a given minimum rating.', 'admin-text', 'site-reviews'),
                'maximum' => max(1, glsr()->filterInt('const/MAX_RATING', Rating::MAX_RATING)),
                'minimum' => max(0, glsr()->filterInt('const/MIN_RATING', Rating::MIN_RATING)),
                'sanitize_callback' => 'absint',
                'type' => 'integer',
            ],
            'status' => [
                'description' => _x('Limit result set to reviews containing a given status.', 'admin-text', 'site-reviews'),
                'enum' => ['all', 'approved', 'pending', 'publish', 'unapproved'],
                'type' => 'string',
            ],
            'terms' => [
                'description' => _x('Limit result set to reviews submitted with terms accepted.', 'admin-text', 'site-reviews'),
                'type' => 'boolean',
            ],
            'type' => [
                'description' => _x('Limit result set to reviews containing a given review type.', 'admin-text', 'site-reviews'),
                'enum' => glsr()->retrieveAs('array', 'review_types', []),
                'type' => 'string',
            ],
            'user__in' => [
                'default' => [],
                'description' => _x('Limit result set to reviews authored by specific users.', 'admin-text', 'site-reviews'),
                'items' => [
                    'maxLength' => Limits::SLUG,
                    'type' => ['integer', 'string'],
                ],
                'maxItems' => Limits::ITEMS,
                'type' => 'array',
            ],
            'user__not_in' => [
                'default' => [],
                'description' => _x('Ensure result set excludes reviews authored by specific users.', 'admin-text', 'site-reviews'),
                'items' => [
                    'maxLength' => Limits::SLUG,
                    'type' => ['integer', 'string'],
                ],
                'maxItems' => Limits::ITEMS,
                'type' => 'array',
            ],
            'verified' => [
                'description' => _x('Limit result set to verified status.', 'admin-text', 'site-reviews'),
                'type' => 'boolean',
            ],
        ];
        $parameters = glsr()->filterArray('rest-api/reviews/parameters', $parameters);
        $parameters['context'] = $context;
        $parameters += $this->rendered();
        ksort($parameters);
        return $parameters;
    }

    /**
     * The arguments of a rendered response.
     */
    public function rendered(): array
    {
        $hide = [
            'description' => _x('The parts to hide in the rendered HTML, joined by commas.', 'admin-text', 'site-reviews'),
            'maxLength' => Limits::TEXT_LINE,
            'type' => 'string',
        ];
        return [
            '_hide' => $hide,
            '_rendered' => [
                'description' => _x('Whether to answer with the rendered HTML instead of the data.', 'admin-text', 'site-reviews'),
                'type' => 'boolean',
            ],
            '_rendered_hide' => $hide,
        ];
    }
}
