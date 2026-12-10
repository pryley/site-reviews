<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Helpers\Text;

/**
 * Parses a value as plain text or as HTML with allowed tags and attributes.
 */
class HtmlParser
{
    protected string $value;

    public function __construct(string $value)
    {
        $this->value = $value;
    }

    /**
     * Get the value as HTML with only the allowed tags and attributes.
     *
     * @param array<string, array<string, mixed>> $allowedHtml
     */
    public function html(array $allowedHtml): string
    {
        $html = $this->withoutHtmlComments();
        // remove markup declarations (i.e. <!doctype html>)
        $html = preg_replace('/<!(?!--)[^<>]*>/', '', $html) ?? $html;
        // normalize line breaks typed as a reference
        $html = preg_replace('/&#(?:0*1[03]|x0*[ad]);/i', "\n", $html) ?? $html;
        // normalize no-break spaces typed as a reference
        $html = preg_replace('/&(?:nbsp|#0*160|#[xX]0*[aA]0);/', "\u{00A0}", $html) ?? $html;
        // convert < to an entity if it doesn't start a tag
        $html = preg_replace('/<(?!\/?[a-zA-Z]|\?)/', '&lt;', $html) ?? $html;
        $html = glsr(Kses::class)->filter($html, $allowedHtml);
        if ([] !== $allowedHtml) {
            $html = force_balance_tags($html);
            // convert a lone carriage return to a line break
            return trim(preg_replace('/\r(?!\n)/', "\n", $html) ?? $html);
        }
        // decode the quotes of text that has no tags
        $html = str_replace(['&quot;', '&#034;', '&#34;'], '"', $html);
        $html = str_replace(['&apos;', '&#039;', '&#39;'], "'", $html);
        return trim($html);
    }

    /**
     * Get the value as plain text.
     */
    public function text(): string
    {
        $text = Text::decode($this->html([]));
        // remove < before a tag name or shortcode, or at the end
        $text = preg_replace('/<+(?=[a-zA-Z\/!?\[])|(?:<\s*)+$/', '', $text) ?? str_replace('<', '', $text);
        return trim($text);
    }

    /**
     * The value without WordPress block comments (<!-- wp:… --> and <!-- /wp:… -->).
     */
    public function withoutBlockComments(): string
    {
        // (*COMMIT) stops at an unclosed comment
        return preg_replace('/<!--\s*\/?wp:(*COMMIT).*?-->/s', '', $this->value) ?? $this->value;
    }

    /**
     * The value without HTML comments.
     */
    public function withoutHtmlComments(): string
    {
        // (*COMMIT) stops at an unclosed comment
        return preg_replace('/<!--(*COMMIT).*?-->/s', '', $this->value) ?? $this->value;
    }
}
