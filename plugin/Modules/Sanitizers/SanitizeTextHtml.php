<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Limits;

/**
 * Returns unslashed data.
 */
class SanitizeTextHtml extends StringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_TEXT_HTML;

    /** @var array<string, string[]> */
    public const ALLOWED_ATTRIBUTES = [
        'a' => ['href', 'rel', 'target', 'title'],
    ];

    /** @var string[] */
    public const DEFAULT_TAGS = [
        'em', 'mark', 'strong',
    ];

    /** @var string[] */
    public const REFUSED_TAGS = [
        'iframe', 'meta', 'noembed', 'noframes', 'plaintext', 'script', 'style', 'textarea', 'title', 'xmp',
    ];

    /**
     * @return array<string, array<string, true|array<string, mixed>>>
     */
    public function allowedHtml(): array
    {
        $tags = array_merge(static::DEFAULT_TAGS, array_filter(array_map('trim', $this->args)));
        $rules = [ // the kses rules of a link's attributes, as a WordPress comment has them
            'rel' => [
                'value_callback' => fn (string $rel): bool => !in_array('opener', preg_split('/\s+/', strtolower(trim($rel))) ?: [], true),
            ],
            'target' => [
                'values' => ['_blank', '_parent', '_self', '_top'],
            ],
        ];
        $postHtml = wp_kses_allowed_html('post');
        $allowedHtml = [];
        foreach (array_keys(Arr::restrictKeys($postHtml, $tags)) as $tag) {
            $allowedHtml[$tag] = array_fill_keys(static::ALLOWED_ATTRIBUTES[$tag] ?? [], true);
            if ('a' === $tag) {
                $allowedHtml[$tag] = array_replace($allowedHtml[$tag], array_intersect_key($rules, $allowedHtml[$tag]));
            }
        }
        $filtered = [];
        foreach (glsr()->filterArray('sanitize/allowed-html', $allowedHtml) as $tag => $attributes) {
            $tag = strtolower(trim((string) $tag));
            if (!isset($postHtml[$tag]) || in_array($tag, static::REFUSED_TAGS, true)) {
                continue; // a filter adds only a tag WordPress lets an author post
            }
            $attributes = array_change_key_case(Arr::consolidate($attributes)); // wp_kses() accepts true for no attributes
            $filtered[$tag] = array_filter(
                $attributes,
                fn ($name) => $this->isPostAttribute((string) $name, $postHtml[$tag]),
                \ARRAY_FILTER_USE_KEY
            );
        }
        return $filtered;
    }

    public function run(): string
    {
        $allowedHtml = $this->allowedHtml();
        $value = $this->kses($this->value());
        $value = html_entity_decode($value, \ENT_QUOTES, 'UTF-8'); // &amp;lt => &lt;
        $value = wp_kses($value, $allowedHtml);
        $value = wp_specialchars_decode($value); // &lt; => <
        $value = wp_kses($value, $allowedHtml); // do this a final time to catch tags inside <script> tag
        return $value;
    }

    /**
     * @param array<string, mixed> $postAttributes the attributes of the tag in WordPress's post list
     */
    protected function isPostAttribute(string $name, array $postAttributes): bool
    {
        if (str_starts_with($name, 'on')) {
            return false;
        }
        if (str_starts_with($name, 'data-') && isset($postAttributes['data-*'])) {
            return true;
        }
        return isset($postAttributes[$name]);
    }
}
