<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

/**
 * A regex pattern for a search and replace.
 */
class SanitizeRegex extends AbstractStringSanitizer
{
    public function run(): string
    {
        $pattern = $this->args[0];
        if (!empty($pattern)) {
            return preg_replace($pattern, '', $this->value()) ?? '';
        }
        return '';
    }
}
