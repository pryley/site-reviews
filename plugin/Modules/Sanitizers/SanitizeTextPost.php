<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Html\Kses;

/**
 * Post content with the HTML tags allowed in a post, blocks and shortcodes are kept.
 * Returns unslashed data.
 */
class SanitizeTextPost extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_TEXT_POST;

    public function run(): string
    {
        // wp_kses_post() allows plugins to rewrite tags used in href attributes
        return glsr(Kses::class)->filter($this->value(), wp_kses_allowed_html('post'));
    }
}
