<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Html\HtmlParser;
use GeminiLabs\SiteReviews\Modules\Html\Kses;

/**
 * Template content with the HTML tags allowed in a post, shortcodes and block comments are removed.
 * Returns unslashed data.
 */
class SanitizeTextTemplate extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_TEXT_TEMPLATE;

    public function run(): string
    {
        $value = strip_shortcodes($this->value());
        $value = (new HtmlParser($value))->withoutBlockComments();
        // convert an unclosed block comment to text
        $value = preg_replace('/<!--(?=\s*\/?wp:)/', '&lt;!--', $value) ?? $value;
        // wp_kses_post() allows plugins to rewrite tags used in href attributes
        return glsr(Kses::class)->filter($value, wp_kses_allowed_html('post'));
    }
}
