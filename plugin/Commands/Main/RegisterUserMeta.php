<?php

namespace GeminiLabs\SiteReviews\Commands\Main;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Defaults\ColumnFilterbyDefaults;

/**
 * The per-user preferences the admin saves through WordPress's users route.
 */
class RegisterUserMeta extends AbstractCommand
{
    public function handle(): void
    {
        $filters = array_keys(glsr(ColumnFilterbyDefaults::class)->defaults());
        register_meta('user', 'edit_'.glsr()->post_type.'_filters', [
            'default' => ['rating'],
            'description' => _x('The filters shown above the reviews table.', 'admin-text', 'site-reviews'),
            'show_in_rest' => [
                'schema' => [
                    'context' => ['edit'], // not on the public users API
                    'items' => [
                        'enum' => $filters,
                        'type' => 'string',
                    ],
                    'maxItems' => count($filters),
                    'type' => 'array',
                ],
            ],
            'single' => true,
            'type' => 'array',
        ]);
        $this->pass();
    }
}
