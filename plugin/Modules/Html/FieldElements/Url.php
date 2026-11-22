<?php

namespace GeminiLabs\SiteReviews\Modules\Html\FieldElements;

class Url extends Text
{
    public const MAX_LENGTH = 250; // the url column of the ratings table

    public function required(): array
    {
        return [
            'validation' => 'url',
        ];
    }
}
