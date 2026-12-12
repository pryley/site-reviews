<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Str;

/**
 * This allows lowercase alphanumeric characters, dashes and underscores.
 * A unique value is generated if the result is empty.
 */
class SanitizeIdUnique extends AbstractStringSanitizer
{
    public function run(): string
    {
        $value = (new SanitizeId($this->value))->run();
        if (empty($value)) {
            $value = sanitize_key(base64_encode(random_bytes(12)));
            $value = substr($value, 0, 8);
            $value = Str::prefix($value, $this->args[0] ?: glsr()->prefix);
        }
        return $value;
    }
}
