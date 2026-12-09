<?php

namespace GeminiLabs\SiteReviews\Helpers;

use GeminiLabs\SiteReviews\Modules\Html\Excerpt;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeTextHtml;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeTextPlain;

class Text
{
    /**
     * Get the value of an attribute from the first $tag in the HTML.
     */
    public static function attribute(string $html, string $tag, string $name): string
    {
        $processor = new \WP_HTML_Tag_Processor($html);
        $value = $processor->next_tag($tag) ? $processor->get_attribute($name) : '';
        return is_string($value) ? $value : '';
    }

    /**
     * Convert the text smilies to emoji.
     */
    public static function convertEmoji(string $text): string
    {
        global $wpsmiliestrans;
        $smilies = $wpsmiliestrans;
        foreach ((array) $wpsmiliestrans as $smiley => $value) {
            if (1 !== preg_match('/^[^\x00-\x7F]+$/', (string) $value)) { // an emoji has no ASCII character
                $wpsmiliestrans[$smiley] = $smiley;
            }
        }
        $text = convert_smilies($text);
        $wpsmiliestrans = $smilies;
        return $text;
    }

    /**
     * Decode the character references in the text.
     */
    public static function decode(?string $text): string
    {
        $text = convert_invalid_entities((string) $text); // the Windows codes such as &#150;
        $text = html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        return wp_kses_no_null($text, ['slash_zero' => 'keep']); // keep a typed \0
    }

    /**
     * Encode the brackets and braces of rendered HTML.
     */
    public static function escapeShortcodes(string $html): string
    {
        $entities = [ // do_shortcode() turns &#91; back into a bracket but leaves &#091; alone
            '&#91;' => '&#091;',
            '&#93;' => '&#093;',
            '[' => '&#091;',
            ']' => '&#093;',
            '{' => '&#123;',
            '}' => '&#125;',
        ];
        // skip script and style elements because browsers don't decode entities in them
        $result = preg_replace_callback(
            '~<(script|style)\b.*?</\1\s*>|&#9[13];|[\[\]{}]~is',
            fn ($matches) => empty($matches[1]) ? $entities[$matches[0]] : $matches[0],
            $html
        );
        if (null === $result) {
            glsr_log()->warning('Text::escapeShortcodes: '.preg_last_error_msg());
            return strtr($html, $entities);
        }
        return $result;
    }

    /**
     * Get the excerpt of the text.
     *
     * @param string[] $allowedTags
     */
    public static function excerpt(?string $text, int $limit = 55, bool $splitWords = true, array $allowedTags = []): string
    {
        return (new Excerpt($text, $limit, $splitWords, $allowedTags))->html();
    }

    /**
     * Get the initials of a name.
     */
    public static function initials(?string $name, string $initialPunctuation = ''): string
    {
        preg_match_all('/(?<=\s|\b)\p{L}/u', (string) $name, $matches); // match first letter of each word
        $result = (string) array_reduce($matches[0] ?? [], function ($carry, $word) use ($initialPunctuation) {
            $initial = mb_substr($word, 0, 1, 'UTF-8');
            $initial = mb_strtoupper($initial, 'UTF-8');
            return $carry.$initial.$initialPunctuation;
        });
        return trim($result);
    }

    /**
     * Get the text with extra spaces removed and line breaks normalized.
     */
    public static function multiline(string $text): string
    {
        $text = preg_replace('/[\t ]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/(?: ?\R ?)+/u', "\n\n", $text) ?? $text; // every line break is a paragraph
        return mb_trim($text, null, 'UTF-8');
    }

    /**
     * Format a name as the first name or with initials.
     *
     * @param string $nameFormat  first|first_initial|last_initial|initials
     * @param string $initialType period|period_space|space
     */
    public static function name(?string $name, string $nameFormat = '', string $initialType = 'space'): string
    {
        $names = preg_split('/\W/u', (string) $name, 0, \PREG_SPLIT_NO_EMPTY) ?: [];
        $firstName = (string) array_shift($names);
        $lastName = (string) array_pop($names);
        $nameFormat = Str::restrictTo('first,first_initial,last_initial,initials', $nameFormat, '');
        $initialType = Str::restrictTo('period,period_space,space', $initialType, 'space');
        $initialTypes = [
            'period' => '.',
            'period_space' => '. ',
            'space' => ' ',
        ];
        $initialPunctuation = $initialTypes[$initialType];
        if ('initials' === $nameFormat) {
            return static::initials($name, $initialPunctuation);
        }
        $firstNameInitial = static::initials($firstName).$initialPunctuation;
        $lastNameInitial = $lastName ? static::initials($lastName).$initialPunctuation : '';
        $nameFormats = [
            'first' => $firstName,
            'first_initial' => $firstNameInitial.$lastName,
            'last_initial' => "{$firstName} {$lastNameInitial}",
        ];
        return trim((string) Arr::get($nameFormats, $nameFormat, $name));
    }

    /**
     * Sanitize the text and prepare it for display.
     *
     * @param string[] $allowedTags
     */
    public static function normalize(?string $text, array $allowedTags = []): string
    {
        $sanitizer = empty($allowedTags) ? new SanitizeTextPlain($text, ['multiline']) : new SanitizeTextHtml($text, $allowedTags);
        $text = $sanitizer->run();
        $text = str_replace(']]>', ']]&gt;', $text);
        $text = static::multiline($text);
        $text = wptexturize($text); // straight quotes to curly quotes, etc.
        $text = ent2ncr($text); // named entities to numbered entities
        $text = convert_chars($text); // lone & characters to &#038;
        $text = convert_invalid_entities($text);
        $text = static::convertEmoji($text);
        return static::escapeShortcodes($text);
    }

    /**
     * The text as HTML paragraphs.
     *
     * @param string[] $allowedTags
     */
    public static function paragraphs(?string $text, array $allowedTags = []): string
    {
        return wpautop(static::normalize($text, $allowedTags));
    }

    /**
     * Get the text with line breaks and extra spaces removed.
     */
    public static function singleline(string $text): string
    {
        $text = preg_replace('/(?:[\t ]|\R)+/u', ' ', $text) ?? $text;
        return mb_trim($text, null, 'UTF-8');
    }
}
