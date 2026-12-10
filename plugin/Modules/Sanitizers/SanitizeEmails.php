<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeEmails extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_EMAILS;

    public function run(): string
    {
        // split on commas, semicolons and spaces
        $emails = preg_split('/[\s,;]+/', $this->value()) ?: [];
        $emails = array_map(fn ($email) => sanitize_email($email), $emails);
        return implode(',', array_filter($emails));
    }
}
