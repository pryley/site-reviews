<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeVersion extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_VERSION;

    public function run(): string
    {
        $pattern = '/^(\d+\.){0,2}\d+(?:-[a-z]+(?:\.\d+|\d+)?)?$/i';
        if (1 === preg_match($pattern, $this->value(), $matches)) {
            return $matches[0];
        }
        return '';
    }
}
