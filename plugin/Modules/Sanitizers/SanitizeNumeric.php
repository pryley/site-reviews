<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

class SanitizeNumeric extends AbstractStringSanitizer
{
    public function run(): string
    {
        return is_numeric($this->value) ? $this->value() : '';
    }
}
