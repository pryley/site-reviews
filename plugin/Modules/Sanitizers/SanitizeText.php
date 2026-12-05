<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

/**
 * Text with no tags, can be single or multiline.
 */
class SanitizeText extends StringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_TEXT;
    public const MAX_LENGTH_MULTILINE = Limits::SANITIZER_TEXT_MULTILINE;

    public function maxLength(): int
    {
        return 'multiline' === $this->args[0]
            ? static::MAX_LENGTH_MULTILINE
            : static::MAX_LENGTH;
    }

    public function run(): string
    {
        $value = $this->kses($this->value());
        $value = html_entity_decode($value, \ENT_QUOTES, 'UTF-8'); // &amp;lt => &lt;
        $value = wp_specialchars_decode($value); // &lt; => <
        $value = wp_strip_all_tags($value);
        return sanitize_text_field($value);
    }
}
