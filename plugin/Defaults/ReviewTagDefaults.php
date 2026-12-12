<?php

namespace GeminiLabs\SiteReviews\Defaults;

/**
 * Restricts a tag declared in ReviewTagsDefaults to these keys.
 */
class ReviewTagDefaults extends AbstractDefaults
{
    public array $casts = [
        'display' => 'bool',
        'insert' => 'bool',
    ];

    public array $enums = [
        'group' => ['default', 'other'],
    ];

    public array $sanitize = [
        'description' => 'text',
        'group' => 'text',
        'label' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'description' => '', // the editor's tooltip for the tag
            'display' => false, // if the tag can be used in a review builder
            'group' => 'other',
            'insert' => false, // if the tag can be used in a review template
            'label' => '', // the tag's name in a review builder
        ];
    }
}
