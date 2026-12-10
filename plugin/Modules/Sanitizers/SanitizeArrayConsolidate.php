<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Arr;

class SanitizeArrayConsolidate extends AbstractArraySanitizer
{
    public function run(): array
    {
        return array_slice(Arr::consolidate($this->value), 0, static::MAX_ITEMS, true);
    }
}
