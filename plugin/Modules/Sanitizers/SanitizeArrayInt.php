<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Arr;

class SanitizeArrayInt extends AbstractArraySanitizer
{
    public function run(): array
    {
        return Arr::uniqueInt($this->splitValue(), true); // use absint
    }
}
