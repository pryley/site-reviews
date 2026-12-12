<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Date;

class SanitizeTimestamp extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_TIMESTAMP;

    public function run(): string
    {
        $timestamp = $this->value();
        if (glsr(Date::class)->isTimestamp($timestamp)) {
            return $timestamp;
        }
        return ''; // return an empty string if invalid
    }
}
