<?php

namespace GeminiLabs\SiteReviews\Defaults;

class UploadedFileDefaults extends AbstractDefaults
{
    public array $casts = [
        'error' => 'int',
        'name' => 'string',
        'size' => 'int',
        'tmp_name' => 'string',
        'type' => 'string',
    ];

    protected function defaults(): array
    {
        return [
            'error' => -1,
            'name' => '',
            'size' => 0,
            'tmp_name' => '',
            'type' => '',
        ];
    }
}
