<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeEmail extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_EMAIL;

    public function run(): string
    {
        $value = $this->value();
        if ('' !== $value && in_array($value, $this->args, true)) { // a tag such as {admin_email}
            return $value;
        }
        return sanitize_email($value);
    }
}
