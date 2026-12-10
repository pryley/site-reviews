<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Limits;

/**
 * Text with no tags, can be single or multiline.
 */
class SanitizeText extends AbstractStringSanitizer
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
        $text = $this->text();
        if ('multiline' === $this->args[0]) {
            return Text::multiline($text);
        }
        return Text::singleline($text);
    }
}
