<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults as Defaults;

class ImportResultDefaults extends Defaults
{
    public array $casts = [
        'attachments' => 'int',
        'duplicates' => 'int',
        'failed' => 'int',
        'imported' => 'int',
        'skipped' => 'int',
    ];

    public array $sanitize = [
        'message' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'attachments' => 0,
            'duplicates' => 0, // skipped because the review exists
            'failed' => 0, // skipped because the review was not created
            'imported' => 0,
            /* translators: %1$d: number of records imported, %2$d: total number of records */
            'message' => _x('Imported %1$d of %2$d', 'admin-text', 'site-reviews'),
            'skipped' => 0, // every record that is not imported
        ];
    }
}
