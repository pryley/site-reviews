<?php

namespace GeminiLabs\SiteReviews\Defaults;

class TemplateTagsArgsDefaults extends AbstractDefaults
{
    /**
     * The values that should be cast before sanitization is run.
     * This is done before $sanitize and $enums.
     */
    public array $casts = [
        'normalize' => 'bool',
    ];

    /**
     * The values that should be sanitized.
     * This is done after $casts and before $enums.
     */
    public array $sanitize = [
        'exclude' => 'array-consolidate',
        'html_tags' => 'array-consolidate',
        'include' => 'array-consolidate',
        'insert' => 'array-consolidate',
        'text_tags' => 'array-consolidate',
    ];

    protected function defaults(): array
    {
        return [
            'exclude' => [],
            'html_tags' => [ // the tags whose value is markup
                'review_assigned_links',
                'review_link',
                'review_response',
            ],
            'include' => [],
            'insert' => [], // the label of each tag to add
            'normalize' => true, // if a value is curled and escaped
            'text_tags' => [ // the tags whose value is typed text
                'review_assigned_posts',
                'review_assigned_terms',
                'review_assigned_users',
                'review_author',
                'review_categories',
                'review_content',
                'review_response',
                'review_title',
            ],
        ];
    }

    /**
     * The values restricted to the defaults, a passed list of tags in place of its default.
     */
    protected function restrict(array $values = []): array
    {
        $restricted = parent::restrict($values);
        foreach (['html_tags', 'text_tags'] as $key) {
            if (array_key_exists($key, $values)) {
                $restricted[$key] = $values[$key];
            }
        }
        return $restricted;
    }
}
