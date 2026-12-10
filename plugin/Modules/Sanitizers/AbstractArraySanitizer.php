<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Limits;

abstract class AbstractArraySanitizer extends AbstractSanitizer
{
    public const MAX_ITEMS = Limits::SANITIZER_ARRAY_ITEMS;

    abstract public function run(): array;

    public function isOverLimit(): bool
    {
        return count(Cast::toArray($this->value)) > static::MAX_ITEMS;
    }

    /**
     * The value as an array with comma-separated strings split into separate items.
     */
    protected function splitValue(): array
    {
        $values = [];
        foreach ($this->value() as $value) {
            $values[] = is_string($value) ? Arr::convertFromString($value) : [$value];
        }
        $values = array_slice(array_merge([], ...$values), 0, static::MAX_ITEMS);
        return array_map(
            fn ($value) => is_string($value) ? mb_substr($value, 0, SanitizeText::MAX_LENGTH, 'UTF-8') : $value,
            $values
        );
    }

    /**
     * The value as an array, limited to MAX_ITEMS.
     */
    protected function value(): array
    {
        return array_slice(Cast::toArray($this->value), 0, static::MAX_ITEMS, true);
    }
}
