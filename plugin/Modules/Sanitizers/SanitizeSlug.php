<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

/**
 * This allows lowercase alphannumeric characters, underscores, and dashes.
 */
class SanitizeSlug extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_SLUG;

    public function run(): string
    {
        return sanitize_title($this->value());
    }

    protected function fullValue(): string
    {
        return (new SanitizeText($this->value))->run();
    }
}
