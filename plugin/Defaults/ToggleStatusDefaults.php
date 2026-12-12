<?php

namespace GeminiLabs\SiteReviews\Defaults;

class ToggleStatusDefaults extends AbstractDefaults
{
    public array $casts = [
        'post_id' => 'int',
        'status' => 'string',
    ];

    public array $enums = [
        'status' => ['approve', 'pending', 'publish', 'unapprove'],
    ];

    protected function defaults(): array
    {
        return [
            'post_id' => 0,
            'status' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        $values['status'] = in_array($values['status'], ['approve', 'publish'])
            ? 'publish'
            : 'pending';
        return $values;
    }
}
