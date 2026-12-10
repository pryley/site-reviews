<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;

class SanitizeUserIds extends AbstractArraySanitizer
{
    public function run(): array
    {
        return Arr::uniqueInt(
            array_map([Helper::class, 'getUserId'], $this->splitValue())
        );
    }
}
