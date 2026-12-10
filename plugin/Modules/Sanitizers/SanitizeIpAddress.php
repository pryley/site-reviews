<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeIpAddress extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_IP_ADDRESS;

    public function run(): string
    {
        $value = sanitize_text_field($this->value());
        if (false === filter_var($value, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4 | \FILTER_FLAG_IPV6)) {
            return '';
        }
        return $value;
    }
}
