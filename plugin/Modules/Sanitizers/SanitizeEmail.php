<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeEmail extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_EMAIL;

    public function run(): string
    {
        return sanitize_email($this->value());
    }
}
