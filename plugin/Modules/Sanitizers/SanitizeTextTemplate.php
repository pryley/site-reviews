<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

/**
 * Returns unslashed data.
 */
class SanitizeTextTemplate extends StringSanitizer
{
    public function run(): string
    {
        // wp_kses_post() allows plugins to rewrite tags used in href attributes
        return wp_kses($this->value(), wp_kses_allowed_html('post'));
    }
}
