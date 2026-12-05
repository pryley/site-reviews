<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

/**
 * Returns unslashed data.
 */
class SanitizeTextTemplate extends StringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_TEXT_TEMPLATE;

    public function run(): string
    {
        // wp_kses_post() allows plugins to rewrite tags used in href attributes
        return wp_kses($this->value(), wp_kses_allowed_html('post'));
    }
}
