<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

class SanitizeAttrStyle extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_ATTR_STYLE;

    /**
     * @param string $css the declaration without the functions WordPress allows
     *
     * @filter safecss_filter_attr_allow_css
     */
    public function allowColorFunctions($isAllowed, $css): bool
    {
        if ($isAllowed) {
            return true;
        }
        // rgb(), rgba(), hsl() and hsla() that hold numbers, percentages, angles and separators
        $css = preg_replace('/\b(?:rgb|hsl)a?\((?:[\d\s.,%\/+-]++|deg|grad|rad|turn|none)++\)/i', '', $css) ?? $css;
        return 0 === preg_match('%[\\\(&=}]|/\*%', $css); // the test WordPress runs, on what is left
    }

    public function run(): string
    {
        add_filter('safecss_filter_attr_allow_css', [$this, 'allowColorFunctions'], 10, 2);
        // decode a style that was sanitized before
        // @phpstan-ignore siteReviews.decodedText (a style attribute, filtered by safecss_filter_attr())
        $css = safecss_filter_attr(\WP_HTML_Decoder::decode_attribute($this->value()));
        remove_filter('safecss_filter_attr_allow_css', [$this, 'allowColorFunctions'], 10);
        if ('' === $css) {
            return '';
        }
        $rules = [];
        foreach (explode(';', $css) as $declaration) {
            $parts = explode(':', trim($declaration), 2);
            [$property, $value] = array_pad($parts, 2, '');
            $property = trim(strtolower($property));
            if ('' === $property) {
                continue;
            }
            $value = trim($value);
            if ('' === $value) {
                unset($rules[$property]); // remove empty properties
                continue;
            }
            $rules[$property] = "{$property}:{$value}";
        }
        if (empty($rules)) {
            return '';
        }
        return esc_attr(implode(';', $rules).';');
    }
}
