<?php

namespace GeminiLabs\SiteReviews\Helpers;

use GeminiLabs\SiteReviews\Modules\Html\Builder;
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
     * @param string[] $allowedTags
     */
    public static function excerpt(?string $text, int $limit = 55, bool $splitWords = true, array $allowedTags = []): string
    {
        [$text, $map] = static::replaceTags(static::normalize($text, $allowedTags));
        $excerptLength = $limit;
        if ($splitWords) {
            $excerpt = static::words(static::decode($text), $limit);
            $excerptLength = mb_strlen($excerpt);
        }
        $paragraphs = static::extractParagraphs($text, $excerptLength);
        $text = implode(\PHP_EOL, $paragraphs);
        return static::restoreTags($text, $map);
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
     * Get the text with line breaks and extra spaces removed.
     */
    public static function singleline(string $text): string
    {
        $text = preg_replace('/(?:[\t ]|\R)+/u', ' ', $text) ?? $text;
        return mb_trim($text, null, 'UTF-8');
    }

    /**
     * Normalize the text and wrap it in paragraph tags.
     *
     * @param string[] $allowedTags
     */
    public static function text(?string $text, array $allowedTags = []): string
    {
        return wpautop(static::normalize($text, $allowedTags));
    }

    public static function wordCount(?string $text): int
    {
        $text = wp_strip_all_tags((string) $text, true);
        $iterator = static::iterator($text);
        if (empty($iterator)) {
            return count(preg_split('/[^\p{L}\p{N}\']+/u', $text));
        }
        $wordCount = 0;
        while (\IntlBreakIterator::DONE !== $iterator->next()) {
            if (\IntlBreakIterator::WORD_NONE !== $iterator->getRuleStatus()) {
                ++$wordCount;
            }
        }
        return $wordCount;
    }

    public static function words(?string $text, int $limit = 0): string
    {
        $stringLength = static::excerptIntlSplit((string) $text, $limit);
        return mb_substr((string) $text, 0, $stringLength);
    }

    /**
     * The length in $text of its first $length characters as decode() counts them.
     */
    protected static function encodedLength(string $text, int $length): int
    {
        if ($length < 1) {
            return 0;
        }
        preg_match_all('/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);|./isu', $text, $matches);
        $encoded = 0;
        $decoded = 0;
        foreach ($matches[0] as $unit) {
            $encoded += mb_strlen($unit);
            $decoded += mb_strlen(static::decode($unit));
            if ($decoded >= $length) {
                break;
            }
        }
        return $encoded;
    }

    protected static function excerptIntlSplit(string $text, int $limit): int
    {
        $iterator = static::iterator($text);
        if (empty($iterator)) {
            return static::excerptSplit((string) $text, $limit);
        }
        $stringLength = 0;
        $wordCount = 0;
        foreach ($iterator->getPartsIterator() as $part) {
            $stringLength += mb_strlen($part);
            if (\IntlBreakIterator::WORD_NONE === $iterator->getRuleStatus()) {
                continue;
            }
            if (++$wordCount === $limit) {
                break;
            }
        }
        return $stringLength;
    }

    protected static function excerptSplit(string $text, int $limit): int
    {
        $length = mb_strlen($text);
        if ($limit < 1) {
            return $length;
        }
        preg_match('/^\s*+(?:\S++\s*+){1,'.$limit.'}/u', $text, $matches);
        $match = $matches[0] ?? '';
        if ($length === mb_strlen($match)) {
            return $length;
        }
        return mb_strlen(rtrim($match));
    }

    protected static function extractParagraphs(string $text, int $length): array
    {
        $paragraphs = preg_split('/\R+/um', $text);
        $paragraphs = array_map('trim', $paragraphs);
        $lastIndex = count($paragraphs) - 1;
        foreach ($paragraphs as $index => &$paragraph) {
            $paragraphLength = mb_strlen(static::decode($paragraph));
            if ($length > $paragraphLength || ($length === $paragraphLength && $index === $lastIndex)) {
                $paragraph = sprintf('<p>%s</p>', $paragraph);
                $length -= $paragraphLength;
                continue;
            }
            if ($length > 0) {
                $cut = static::encodedLength($paragraph, $length);
                $hidden = mb_substr($paragraph, $cut);
                $visible = mb_substr($paragraph, 0, $cut);
                $paragraph = glsr(Builder::class)->p([
                    'class' => 'glsr-hidden-text',
                    'data-show-less' => __('Show less', 'site-reviews'),
                    'data-show-more' => __('Show more', 'site-reviews'),
                    'data-trigger' => glsr_get_option('reviews.excerpts_action') ?: 'expand',
                    'text' => sprintf('%s<span class="glsr-hidden">%s</span>', $visible, $hidden),
                ]);
                $length = 0;
                continue;
            }
            $paragraph = glsr(Builder::class)->p([
                'class' => 'glsr-hidden',
                'text' => $paragraph,
            ]);
        }
        return $paragraphs;
    }

    /**
     * @return \IntlRuleBasedBreakIterator|null
     */
    protected static function iterator(string $text)
    {
        if (!extension_loaded('intl')) {
            return null;
        }
        $iterator = \IntlRuleBasedBreakIterator::createWordInstance('');
        if (!$iterator instanceof \IntlRuleBasedBreakIterator) { // has getRuleStatus()
            return null;
        }
        $normalizedText = \Normalizer::normalize($text);
        if (empty($normalizedText)) {
            return null;
        }
        if (!$iterator->setText($normalizedText)) {
            return null;
        }
        return $iterator;
    }

    protected static function replaceTags(string $text): array
    {
        $map = [];
        $text = str_replace('⍈', '&#x2348;', $text); // a ⍈ in the text is not a placeholder
        $result = preg_replace_callback('|<([a-z]+)[^>]*?>.*?</\\1>|siu', function ($matches) use (&$map) {
            $map[] = $matches[0];
            return '⍈';
        }, $text);
        return is_null($result)
            ? [$text, []]
            : [$result, $map];
    }

    protected static function restoreTags(string $text, array $map = []): string
    {
        if (empty($map)) {
            return $text;
        }
        $i = 0;
        $result = preg_replace_callback('|⍈|u', function ($matches) use (&$i, $map) {
            return $map[$i++] ?? '';
        }, $text);
        return $result ?? $text;
    }
}
