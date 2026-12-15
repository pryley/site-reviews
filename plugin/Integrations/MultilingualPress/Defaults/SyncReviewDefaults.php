<?php

namespace GeminiLabs\SiteReviews\Integrations\MultilingualPress\Defaults;

use GeminiLabs\SiteReviews\Defaults\CustomFieldsDefaults;
use GeminiLabs\SiteReviews\Defaults\UpdateReviewDefaults;

class SyncReviewDefaults extends UpdateReviewDefaults
{
    public array $guarded = [
        'assigned_posts',
        'assigned_terms',
        'assigned_users',
        'author_id',
        'content',
        'custom',
        'date',
        'date_gmt',
        'ip_address',
        'is_approved',
        'is_pinned',
        'is_verified',
        'response',
        'score',
        'status',
        'title',
        'type',
        'url',
    ];

    public array $mapped = [
        'author' => 'name',
    ];

    protected function normalize(array $values = []): array
    {
        $customKeys = array_keys(glsr(CustomFieldsDefaults::class)->call('merge', $values));
        $this->guarded = array_values(array_unique(array_merge($this->guarded, $customKeys))); // guard all custom keys
        return parent::normalize($values);
    }
}
