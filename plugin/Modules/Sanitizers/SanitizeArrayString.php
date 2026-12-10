<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeArrayString extends AbstractArraySanitizer
{
    public const MAX_ITEMS = Limits::SANITIZER_ARRAY_STRING_ITEMS;
    public const MAX_LENGTH = Limits::SANITIZER_ARRAY_STRING;

    public function isOverLimit(): bool
    {
        if (parent::isOverLimit()) {
            return true;
        }
        $total = 0;
        foreach (array_filter($this->value(), 'is_string') as $value) {
            $text = new SanitizeText($value);
            if ($text->isOverLimit()) {
                return true;
            }
            $total += mb_strlen($text->run(), 'UTF-8');
        }
        return $total > static::MAX_LENGTH;
    }

    public function run(): array
    {
        $values = array_filter($this->value(), 'is_string');
        $total = 0;
        foreach ($values as $key => $value) {
            $value = (new SanitizeText($value))->run();
            $total += mb_strlen($value, 'UTF-8');
            if ($total > static::MAX_LENGTH) {
                // slice the array at the allowed limit
                return array_slice($values, 0, array_search($key, array_keys($values), true), true);
            }
            $values[$key] = $value;
        }
        return $values;
    }
}
