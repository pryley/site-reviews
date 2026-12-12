<?php

namespace GeminiLabs\SiteReviews\Modules\Html\FieldElements;

class Hidden extends AbstractFieldElement
{
    public const MAX_LENGTH = 0; // no limit because the form sets the value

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
