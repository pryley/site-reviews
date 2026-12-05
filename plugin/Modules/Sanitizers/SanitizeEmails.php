<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeEmails extends StringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_EMAILS;

    public function run(): string
    {
        $emails = explode(',', $this->value());
        $emails = array_map(fn ($email) => sanitize_email($email), $emails);
        return implode(',', array_filter($emails));
    }
}
