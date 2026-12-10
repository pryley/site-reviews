<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

class SanitizeAttr extends AbstractStringSanitizer
{
    public function run(): string
    {
        return esc_attr($this->value());
    }
}
