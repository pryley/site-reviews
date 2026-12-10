<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

/**
 * This allows lowercase alphannumeric characters, dashes, and underscores.
 */
class SanitizeId extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_ID;

    public function run(): string
    {
        $value = sanitize_key($this->fullValue());
        $value = preg_replace('/^\d+/', '', $value) ?? '';
        $value = substr($value, 0, static::MAX_LENGTH);
        return esc_attr($value);
    }

    protected function fullValue(): string
    {
        return (new SanitizeText($this->value))->run();
    }
}
