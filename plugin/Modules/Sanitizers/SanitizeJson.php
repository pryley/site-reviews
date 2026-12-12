<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Limits;

class SanitizeJson extends AbstractArraySanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_JSON;

    public const ERROR_CODES = [
        \JSON_ERROR_CTRL_CHAR => 'JSON Error: Control character error, possibly incorrectly encoded',
        \JSON_ERROR_DEPTH => 'JSON Error: The maximum stack depth has been exceeded',
        \JSON_ERROR_INF_OR_NAN => 'JSON Error: One or more NAN or INF values in the value to be encoded',
        \JSON_ERROR_INVALID_PROPERTY_NAME => 'JSON Error: A property name that cannot be encoded was given',
        \JSON_ERROR_RECURSION => 'JSON Error: One or more recursive references in the value to be encoded',
        \JSON_ERROR_STATE_MISMATCH => 'JSON Error: Invalid or malformed JSON',
        \JSON_ERROR_SYNTAX => 'JSON Error: Syntax error',
        \JSON_ERROR_UNSUPPORTED_TYPE => 'JSON Error: A value of a type that cannot be encoded was given',
        \JSON_ERROR_UTF16 => 'JSON Error: Malformed UTF-16 characters, possibly incorrectly encoded',
        \JSON_ERROR_UTF8 => 'JSON Error: Malformed UTF-8 characters, possibly incorrectly encoded',
    ];

    public function run(): array
    {
        $result = $this->value;
        if (is_scalar($this->value) && !Helper::isEmpty($this->value)) {
            $json = trim(Cast::toString($this->value));
            if (mb_strlen($json, 'UTF-8') > static::MAX_LENGTH) {
                glsr_log()->error(sprintf('JSON Error: The value is longer than %d characters', static::MAX_LENGTH));
                return [];
            }
            $result = json_decode($json, true); // as an associative array
            // decode a value that was sent encoded
            if (\JSON_ERROR_NONE !== json_last_error()) {
                // @phpstan-ignore siteReviews.decodedText (JSON, decoded before it is parsed)
                $json = html_entity_decode($json, \ENT_QUOTES, 'UTF-8'); // &amp;lt => &lt;
                // @phpstan-ignore siteReviews.decodedText (JSON, decoded before it is parsed)
                $json = wp_specialchars_decode($json); // &lt; => <
                $result = json_decode($json, true);
            }
            $error = json_last_error();
            if (array_key_exists($error, static::ERROR_CODES)) {
                glsr_log()->error(static::ERROR_CODES[$error])->debug($this->value);
                $result = [];
            }
        }
        return array_slice(Arr::consolidate($result), 0, static::MAX_ITEMS, true);
    }
}
