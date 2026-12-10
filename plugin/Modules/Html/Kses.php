<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

/**
 * Runs wp_kses() and gives the results of WordPress 7.2 on WordPress 7.1.
 */
class Kses
{
    /**
     * The elements removed with their content in WordPress 7.2.
     *
     * @var string[]
     */
    public const RAW_TEXT_TAGS = [
        'iframe', 'noembed', 'noframes', 'script', 'style', 'textarea', 'title', 'xmp',
    ];

    /**
     * The HTML with only the allowed tags and attributes.
     *
     * @param array<string, array<string, mixed>> $allowedHtml
     */
    public function filter(string $html, array $allowedHtml): string
    {
        // WordPress 7.2 reads &copy as a character
        $html = wp_kses_normalize_entities($html);
        if (function_exists('wp_sanitize_html_kses')) { // added in WordPress 7.2
            return wp_kses($html, $allowedHtml);
        }
        // a < that starts no tag or comment
        $html = preg_replace('/<(?![a-zA-Z\/!?])/', '&lt;', $html) ?? $html;
        $html = $this->withoutUnfinishedToken($html);
        $html = $this->withoutRawText($html, $allowedHtml);
        // WordPress 7.2 doesn't run this filter
        $hasFilter = remove_filter('pre_kses', 'wp_pre_kses_less_than');
        $html = wp_kses($html, $allowedHtml);
        if ($hasFilter) {
            add_filter('pre_kses', 'wp_pre_kses_less_than');
        }
        return $html;
    }

    /**
     * @return array{0: int, 1: bool} the number of tokens and if the HTML ends in an unfinished one
     */
    protected function tokens(string $html): array
    {
        $processor = new \WP_HTML_Tag_Processor($html);
        $count = 0;
        while ($processor->next_token()) {
            ++$count;
        }
        return [$count, $processor->paused_at_incomplete_token()];
    }

    /**
     * The HTML without the content of the raw text elements that aren't allowed,
     * and with the < and > of its attribute values written as entities.
     *
     * @param array<string, array<string, mixed>> $allowedHtml
     */
    protected function withoutRawText(string $html, array $allowedHtml): string
    {
        $processor = new \WP_HTML_Tag_Processor($html);
        while ($processor->next_tag()) {
            $tag = strtolower((string) $processor->get_tag());
            if (in_array($tag, static::RAW_TEXT_TAGS, true) && !isset($allowedHtml[$tag])) {
                $processor->set_modifiable_text('');
            }
            foreach ($processor->get_attribute_names_with_prefix('') ?? [] as $name) {
                // @phpstan-ignore siteReviews.decodedText (written back with set_attribute(), which encodes it)
                $value = $processor->get_attribute($name);
                if (1 !== preg_match('/^[a-z_:][a-z0-9_:.-]*$/', $name)) {
                    $processor->remove_attribute($name); // WordPress 7.2 removes an invalid name
                } elseif (is_string($value) && false !== strpbrk($value, '<>')) {
                    $processor->set_attribute($name, $value); // writes < and > as entities
                }
            }
        }
        return $processor->get_updated_html();
    }

    /**
     * The HTML up to the tag, comment or raw text element that never ends.
     */
    protected function withoutUnfinishedToken(string $html): string
    {
        [$count, $isUnfinished] = $this->tokens($html);
        if (!$isUnfinished) {
            return $html;
        }
        preg_match_all('/</', $html, $matches, PREG_OFFSET_CAPTURE);
        $offsets = array_column($matches[0], 1);
        // find the < of the unfinished token
        $low = 0;
        $high = count($offsets) - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            [$tokens, $isCut] = $this->tokens(substr($html, 0, $offsets[$middle]));
            if ($isCut && $tokens === $count) {
                $high = $middle - 1; // the token starts before this <
            } else {
                $low = $middle;
            }
        }
        return substr($html, 0, $offsets[$low] ?? 0);
    }
}
