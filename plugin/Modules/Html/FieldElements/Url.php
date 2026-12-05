<?php

namespace GeminiLabs\SiteReviews\Modules\Html\FieldElements;

use GeminiLabs\SiteReviews\Limits;

class Url extends Text
{
    public const MAX_LENGTH = Limits::FIELD_URL;

    public function required(): array
    {
        return [
            'validation' => 'url',
        ];
    }
}
