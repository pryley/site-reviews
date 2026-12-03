<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

class SanitizeTextRaw extends StringSanitizer
{
    public function run(): string
    {
        $text = $this->value();
        return preg_replace('/\R/u', "\n", $text) ?? $text; // one kind of line break
    }
}
