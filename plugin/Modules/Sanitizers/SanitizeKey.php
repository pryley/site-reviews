<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Limits;

/**
 * This allows lowercase alphannumeric characters and underscores.
 */
class SanitizeKey extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_KEY;

    public function run(): string
    {
        $value = sanitize_key($this->fullValue());
        $value = substr(Str::snakeCase($value), 0, static::MAX_LENGTH);
        return esc_attr($value);
    }

    protected function fullValue(): string
    {
        return (new SanitizeText($this->value))->run();
    }
}
