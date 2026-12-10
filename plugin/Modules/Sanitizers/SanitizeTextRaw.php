<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

/**
 * Text kept as typed, used for values that are compared but not rendered.
 */
class SanitizeTextRaw extends AbstractStringSanitizer
{
    public const MAX_LENGTH = 0; // no limit

    public function run(): string
    {
        $text = $this->value();
        return preg_replace('/\R/u', "\n", $text) ?? $text; // one kind of line break
    }
}
