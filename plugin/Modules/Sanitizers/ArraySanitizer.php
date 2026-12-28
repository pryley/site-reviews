<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;

abstract class ArraySanitizer extends AbstractSanitizer
{
    public const MAX_ITEMS = 1000;

    abstract public function run(): array;

    /**
     * The first MAX_ITEMS values without repeated strings.
     * A comma-separated string is read as several values.
     */
    protected function splitValue(): array
    {
        $values = [];
        foreach (array_slice($this->value(), 0, static::MAX_ITEMS) as $value) {
            $values[] = is_string($value) ? Arr::convertFromString($value) : [$value];
        }
        $values = array_merge([], ...$values);
        $strings = array_filter($values, 'is_string'); // array_unique() can't compare objects
        $repeated = array_diff_key($strings, array_unique($strings));
        return array_slice(array_diff_key($values, $repeated), 0, static::MAX_ITEMS);
    }

    protected function value(): array
    {
        return Cast::toArray($this->value);
    }
}
