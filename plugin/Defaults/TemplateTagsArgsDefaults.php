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
        'include' => 'array-consolidate',
        'insert' => 'array-consolidate',
    ];

    protected function defaults(): array
    {
        return [
            'exclude' => [],
            'include' => [],
            'insert' => [], // the label of each tag to add
            'normalize' => true, // if a value is curled and escaped
        ];
    }
}
