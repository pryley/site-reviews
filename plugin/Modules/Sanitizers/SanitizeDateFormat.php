<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeDateFormat extends SanitizeText
{
    public const MAX_LENGTH = Limits::SANITIZER_DATE_FORMAT;

    public function run(): string
    {
        $format = $this->value();
        if (!mb_check_encoding($format, 'UTF-8')) {
            return '';
        }
        // block tag openers and invisible/control characters
        if (1 === preg_match('/<|\p{C}/u', $format)) {
            return '';
        }
        $unescaped = preg_replace('/\\\\./su', '', $format);
        if (str_contains($unescaped, '\\')) {
            return ''; // unterminated escape at the end
        }
        // require at least one unescaped token
        if (1 !== preg_match('/[dDjlNSwzWFmMntLoYyaABgGhHisuveIOPpTZcrU]/', $unescaped)) {
            return '';
        }
        return $format;
    }
}
