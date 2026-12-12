<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

/**
 * A class attribute value that allows ":" and does not begin with a number.
 */
class SanitizeAttrClass extends AbstractStringSanitizer
{
    public function run(): string
    {
        $classes = explode(' ', $this->value());
        foreach ($classes as $index => $value) {
            // remove percent-encoded characters
            $value = preg_replace('|%[a-fA-F0-9][a-fA-F0-9]|', '', $value) ?? '';
            // keep letters, numbers, ":", "_" and "-"
            $value = preg_replace('/[^\:\w-]/', '', $value) ?? '';
            // remove the numbers at the start
            $value = preg_replace('/^(\d+)(.*)$/', '$2', $value) ?? '';
            $classes[$index] = trim($value);
        }
        $classes = array_filter(array_unique($classes));
        sort($classes);
        $classes = implode(' ', $classes);
        return $classes;
    }
}
