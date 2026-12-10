<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Html\HtmlParser;

abstract class AbstractStringSanitizer extends AbstractSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_STRING;

    abstract public function run(): string;

    public function isOverLimit(): bool
    {
        return $this->value() !== $this->fullValue();
    }

    public function maxLength(): int
    {
        return static::MAX_LENGTH;
    }

    /**
     * The value before the length limit.
     */
    protected function fullValue(): string
    {
        $value = wp_check_invalid_utf8(Cast::toString($this->value), true);
        $value = wp_kses_no_null($value, ['slash_zero' => 'keep']);
        return trim($value);
    }

    /**
     * The value as encoded HTML with the allowed tags and attributes.
     *
     * @param array<string, array<string, bool>> $allowedHtml
     */
    protected function html(array $allowedHtml): string
    {
        return (new HtmlParser($this->value()))->html($allowedHtml);
    }

    /**
     * The text of the value, with no tag.
     */
    protected function text(): string
    {
        return (new HtmlParser($this->value()))->text();
    }

    /**
     * The value within the length limit.
     */
    protected function value(): string
    {
        $value = $this->fullValue();
        $max = $this->maxLength();
        if ($max < 1) {
            return $value;
        }
        return mb_substr($value, 0, $max, 'UTF-8');
    }
}
