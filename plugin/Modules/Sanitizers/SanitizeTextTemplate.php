<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

/**
 * The HTML a post may hold, with its entities left as they are.
 * Returns unslashed data.
 */
class SanitizeTextTemplate extends StringSanitizer
{
    public function run(): string
    {
        // wp_kses_post() lets Avada rewrite the links
        return wp_kses($this->value(), wp_kses_allowed_html('post'));
    }
}
