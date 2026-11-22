<?php

namespace GeminiLabs\SiteReviews\Modules\Html\FieldElements;

class Hidden extends AbstractFieldElement
{
    public const MAX_LENGTH = 0; // the value is the form's own

    public function required(): array
    {
        return [
            'is_raw' => true,
        ];
    }

    public function tag(): string
    {
        return 'input';
    }
}
