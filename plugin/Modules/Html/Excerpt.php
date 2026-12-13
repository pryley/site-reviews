<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Helpers\Text;

/**
 * Text shown up to a limit of words or characters, with the rest hidden behind "Show more".
 *
 * @phpstan-type Token array{
 *     html: string,
 *     kind: string, // text, open, close, element, elementStart, elementEnd or elementVoid
 *     name?: string, // em, mark or strong
 *     text?: string, // the text inside an element
 * }
 */
class Excerpt
{
    /**
     * @var string a pattern for the marks and punctuation after a character (not opening brackets or quotes)
     */
    protected const AFTER = '(?:\p{M}|(?![\p{Pi}\p{Ps}])\p{P})*';

    /**
     * @var string[] the tags that can be split at the cut
     */
    protected const CUT_TAGS = [
        'em', 'mark', 'strong',
    ];

    /**
     * @var int the most em, mark and strong tags open inside each other
     */
    protected const MAX_NESTED = 2;

    /**
     * @var string the characters of languages written without spaces between words
     */
    protected const NO_SPACES = '\p{Han}\p{Hiragana}\p{Katakana}\p{Khmer}\p{Lao}\p{Myanmar}\p{Thai}\x{30FC}\x{FF70}'; // the long vowel marks (not Katakana before PCRE2 10.40)

    /**
     * @var string[]
     */
    protected array $allowedTags;

    /**
     * @var \IntlRuleBasedBreakIterator|false|null false before the first lookup
     */
    protected $iterator = false;

    protected int $limit;

    protected bool $splitWords;

    protected string $text;

    /**
     * @param string[] $allowedTags the tags allowed besides em, mark and strong (no tags are allowed when empty)
     */
    public function __construct(?string $text, int $limit = 55, bool $splitWords = true, array $allowedTags = [])
    {
        $this->allowedTags = $allowedTags;
        $this->limit = $limit < 1 ? \PHP_INT_MAX : $limit; // 0 means no limit
        $this->splitWords = $splitWords;
        $this->text = (string) $text;
    }

    /**
     * The excerpt as HTML paragraphs.
     */
    public function html(): string
    {
        $paragraphTokens = $this->paragraphTokens(
            $this->tokens(Text::normalize($this->text, $this->allowedTags))
        );
        $html = [];
        $last = array_key_last($paragraphTokens);
        $limit = $this->limit; // the words or characters left to show
        foreach ($paragraphTokens as $index => $tokens) {
            if ($limit < 1) {
                $html[] = $this->hiddenParagraph($tokens);
                continue;
            }
            [$offset, $counted] = $this->cutOffset($tokens, $limit);
            [$visible, $hidden] = $this->cutAt($tokens, $offset);
            // the whole paragraph fits
            if ($limit > $counted || ('' === $hidden && $index === $last)) {
                $html[] = sprintf('<p>%s</p>', $visible.$hidden);
                $limit -= $counted;
            } else {
                $html[] = $this->cutParagraph($visible, $hidden);
                $limit = 0;
            }
        }
        // escape again because the HTML Processor decodes &#091;
        return Text::escapeShortcodes(implode(\PHP_EOL, $html));
    }

    /**
     * The offset after $limit characters.
     *
     * @return array{0: int, 1: int} the byte offset and the characters counted
     */
    protected function charactersOffset(string $text, int $limit): array
    {
        $length = mb_strlen($text, 'UTF-8');
        if ($length <= $limit) {
            return [strlen($text), $length];
        }
        return [strlen(mb_substr($text, 0, $limit, 'UTF-8')), $limit];
    }

    /**
     * The closing tags for the open ones.
     *
     * @param array<int, Token> $open
     *
     * @return array<int, Token>
     */
    protected function closingTags(array $open): array
    {
        return array_map(
            fn ($token) => ['html' => sprintf('</%s>', $token['name']), 'kind' => 'close'],
            array_reverse($open)
        );
    }

    /**
     * The HTML before and after the cut.
     *
     * @param array<int, Token> $tokens
     * @param int               $offset the cut in the paragraph's decoded text
     *
     * @return array{0: string, 1: string}
     */
    protected function cutAt(array $tokens, int $offset): array
    {
        $late = []; // tags that open after the visible part
        $open = [];
        $remaining = $offset; // the text left before the cut
        $visible = '';
        foreach ($tokens as $index => $token) {
            if ('open' === $token['kind'] && 0 === $remaining) {
                $late[] = $token;
                continue;
            }
            [$at, $remaining] = $this->tokenOffset($token, $remaining);
            if (0 === $remaining && $at < strlen($token['html'])) { // check if the cut is in this token
                $closed = $this->tokensToHtml($this->closingTags($open));
                $reopened = $this->tokensToHtml([...$open, ...$late]);
                $rest = $this->tokensToHtml(array_slice($tokens, $index + 1));
                return [
                    $visible.substr($token['html'], 0, $at).$closed,
                    $reopened.substr($token['html'], $at).$rest,
                ];
            }
            $visible .= $this->tokensToHtml($late).$token['html'];
            $open = $this->openTagsAfter([...$open, ...$late], $token);
            $late = [];
        }
        return [$visible.$this->tokensToHtml($late), ''];
    }

    /**
     * Where the cut goes.
     *
     * @param array<int, Token> $tokens
     *
     * @return array{0: int, 1: int} the offset in the decoded text and the words or characters counted
     */
    protected function cutOffset(array $tokens, int $limit): array
    {
        $text = Text::decode(
            implode('', array_map(fn ($token) => $this->tokenText($token), $tokens))
        );
        [$cut, $counted] = $this->splitWords
            ? $this->wordsOffset($text, $limit)
            : $this->charactersOffset($text, $limit);
        $at = 0;
        foreach ($tokens as $token) {
            $end = $at + $this->textLength($token);
            if ('element' === $token['kind'] && $cut > $at && $cut < $end) {
                $cut = $end; // don't cut inside an element
            }
            $at = $end;
        }
        if ('' === trim(substr($text, $cut))) {
            $cut = strlen($text); // only spaces are left
        }
        return [$cut, $counted];
    }

    /**
     * A paragraph with the text after the cut hidden.
     */
    protected function cutParagraph(string $visible, string $hidden): string
    {
        return glsr(Builder::class)->p([
            'class' => 'glsr-hidden-text',
            'data-show-less' => __('Show less', 'site-reviews'),
            'data-show-more' => __('Show more', 'site-reviews'),
            'data-trigger' => glsr_get_option('reviews.excerpts_action') ?: 'expand',
            'text' => sprintf('%s<span class="glsr-hidden">%s</span>', $visible, $hidden),
        ]);
    }

    /**
     * A hidden paragraph after the cut.
     *
     * @param array<int, Token> $tokens
     */
    protected function hiddenParagraph(array $tokens): string
    {
        return glsr(Builder::class)->p([
            'class' => 'glsr-hidden',
            'text' => $this->tokensToHtml($tokens),
        ]);
    }

    /**
     * A text offset as an offset in HTML.
     *
     * @return array{0: int, 1: int} the offset in the HTML and the rest of the text offset
     */
    protected function htmlOffset(string $html, int $offset): array
    {
        $at = 0;
        $end = strlen($html);
        $remaining = $offset; // the text left before the offset
        while ($remaining > 0 && $at < $end) {
            // match an entity or the text before it
            preg_match('/\G(?:&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);|&|[^&]+)/i', $html, $matches, 0, $at);
            $decoded = Text::decode($matches[0]);
            // check if the offset is in this text
            if ('&' !== $matches[0][0] && strlen($decoded) >= $remaining) {
                return [$at + $remaining, 0];
            }
            $at += strlen($matches[0]);
            $remaining = max(0, $remaining - strlen($decoded));
        }
        return [$at, $remaining];
    }

    /**
     * Intl's word iterator. Null if intl is not installed or has no word dictionaries.
     */
    protected function iterator(): ?\IntlRuleBasedBreakIterator
    {
        if (false !== $this->iterator) {
            return $this->iterator;
        }
        $this->iterator = null;
        $iterator = extension_loaded('intl') ? \IntlBreakIterator::createWordInstance('') : null;
        if ($iterator instanceof \IntlRuleBasedBreakIterator) { // has getRuleStatus()
            $iterator->setText('これは'); // two words if intl has a dictionary
            $this->iterator = 2 === count(iterator_to_array($iterator->getPartsIterator()))
                ? $iterator
                : null;
        }
        return $this->iterator;
    }

    /**
     * The tags still open after a token.
     *
     * @param array<int, Token> $open
     * @param Token             $token
     *
     * @return array<int, Token>
     */
    protected function openTagsAfter(array $open, array $token): array
    {
        if ('open' === $token['kind']) {
            $open[] = $token;
        } elseif ('close' === $token['kind']) {
            array_pop($open); // the HTML Processor closes tags in order
        }
        return $open;
    }

    /**
     * The tokens of each paragraph.
     *
     * @param array<int, Token> $tokens
     *
     * @return array<int, array<int, Token>>
     */
    protected function paragraphTokens(array $tokens): array
    {
        $open = [];
        $paragraph = [];
        $paragraphs = [];
        foreach ($tokens as $token) {
            $open = $this->openTagsAfter($open, $token);
            if ('text' === $token['kind']) {
                // split at line breaks
                $lines = preg_split('/\R+/u', $token['html']) ?: [$token['html']];
                $token['html'] = (string) array_pop($lines); // the last line stays in the paragraph
                foreach ($lines as $line) {
                    // close the open tags at the line break
                    $paragraphs[] = $this->trimmed([
                        ...$paragraph,
                        ['html' => $line, 'kind' => 'text'],
                        ...$this->closingTags($open),
                    ]);
                    $paragraph = $open; // open them again in the next paragraph
                }
            }
            $paragraph[] = $token;
        }
        $paragraphs[] = $this->trimmed($paragraph);
        return $paragraphs;
    }

    /**
     * The byte length of a token's decoded text.
     *
     * @param Token $token
     */
    protected function textLength(array $token): int
    {
        return strlen(Text::decode($this->tokenText($token)));
    }

    /**
     * The processor's current token.
     *
     * @return Token
     */
    protected function token(\WP_HTML_Processor $processor): array
    {
        $html = $processor->serialize_token();
        if ('#tag' !== $processor->get_token_type()) {
            return ['html' => $html, 'kind' => 'text'];
        }
        $name = strtolower((string) $processor->get_token_name());
        if (in_array($name, static::CUT_TAGS, true)) {
            return [
                'html' => $html,
                'kind' => $processor->is_tag_closer() ? 'close' : 'open',
                'name' => $name,
            ];
        }
        if ($processor->is_tag_closer()) {
            return ['html' => $html, 'kind' => 'elementEnd'];
        }
        $kind = false === $processor->expects_closer() ? 'elementVoid' : 'elementStart';
        return ['html' => $html, 'kind' => $kind];
    }

    /**
     * Where an offset falls inside a token.
     *
     * @param Token $token
     * @param int   $offset an offset in the paragraph's decoded text
     *
     * @return array{0: int, 1: int} the offset in the token's HTML and the rest of the text offset
     */
    protected function tokenOffset(array $token, int $offset): array
    {
        if ('text' === $token['kind']) {
            return $this->htmlOffset($token['html'], $offset);
        }
        if ('element' === $token['kind'] && 0 === $offset) {
            return [0, 0]; // cut before the element
        }
        return [
            strlen($token['html']),
            max(0, $offset - $this->textLength($token)),
        ];
    }

    /**
     * The HTML as a list of tokens. Any element other than em, mark and strong is one token.
     *
     * @return array<int, Token>
     */
    protected function tokens(string $html): array
    {
        if (!str_contains($html, '<')) {
            return [['html' => $html, 'kind' => 'text']]; // no tags
        }
        $depth = 0; // open tags inside the element
        $tokens = [];
        $processor = \WP_HTML_Processor::create_fragment($html);
        while ($processor && $processor->next_token()) {
            $token = $this->token($processor);
            if (0 === $depth && in_array($token['kind'], ['close', 'open', 'text'], true)) {
                $tokens[] = $token;
                continue;
            }
            if (0 === $depth) {
                $tokens[] = ['html' => '', 'kind' => 'element', 'text' => ''];
            }
            $last = array_key_last($tokens);
            $tokens[$last]['html'] .= $token['html'];
            $tokens[$last]['text'] .= $this->tokenText($token);
            $change = match ($token['kind']) {
                'elementEnd' => -1,
                'elementStart' => 1,
                default => 0,
            };
            $depth = max(0, $depth + $change);
        }
        // the HTML Processor doesn't support this HTML
        if (!$processor || null !== $processor->get_last_error()) {
            return [['html' => wp_strip_all_tags($html), 'kind' => 'text']];
        }
        return $this->withoutDeepTags($tokens);
    }

    /**
     * The tokens joined back into HTML.
     *
     * @param array<int, Token> $tokens
     */
    protected function tokensToHtml(array $tokens): string
    {
        return implode('', array_column($tokens, 'html'));
    }

    /**
     * The text a token shows.
     *
     * @param Token $token
     */
    protected function tokenText(array $token): string
    {
        if ('text' === $token['kind']) {
            return $token['html'];
        }
        return 'element' === $token['kind'] ? $token['text'] : '';
    }

    /**
     * A paragraph without outer spaces.
     *
     * @param array<int, Token> $tokens
     *
     * @return array<int, Token>
     */
    protected function trimmed(array $tokens): array
    {
        $first = array_key_first($tokens);
        $last = array_key_last($tokens);
        if (null !== $first && 'text' === $tokens[$first]['kind']) {
            $tokens[$first]['html'] = ltrim($tokens[$first]['html']);
        }
        if (null !== $last && 'text' === $tokens[$last]['kind']) {
            $tokens[$last]['html'] = rtrim($tokens[$last]['html']);
        }
        return $tokens;
    }

    /**
     * The tokens without tags nested past MAX_NESTED.
     *
     * @param array<int, Token> $tokens
     *
     * @return array<int, Token>
     */
    protected function withoutDeepTags(array $tokens): array
    {
        $depth = 0;
        $kept = [];
        foreach ($tokens as $token) {
            if ('open' === $token['kind']) {
                ++$depth;
            }
            $isTag = in_array($token['kind'], ['close', 'open'], true);
            if (!$isTag || $depth <= static::MAX_NESTED) {
                $kept[] = $token;
            }
            if ('close' === $token['kind']) {
                --$depth;
            }
        }
        return $kept;
    }

    /**
     * Where each word in a run ends.
     *
     * @param string $run text without a space in it
     *
     * @return int[]
     */
    protected function wordEnds(string $run): array
    {
        if (1 !== preg_match('/^\p{P}*['.static::NO_SPACES.']/u', $run)) {
            return [strlen($run)]; // return the run as one word
        }
        $iterator = $this->iterator();
        if (null === $iterator) {
            // match each character with its punctuation
            $pattern = '/\p{P}*['.static::NO_SPACES.']'.static::AFTER.'/u';
            preg_match_all($pattern, $run, $matches, \PREG_OFFSET_CAPTURE);
            return array_map(fn ($match) => $match[1] + strlen($match[0]), $matches[0]);
        }
        $ends = [];
        $iterator->setText($run);
        foreach ($iterator as $end) {
            if (\IntlBreakIterator::WORD_NONE !== $iterator->getRuleStatus()) { // skip punctuation
                // include the punctuation after the word
                preg_match('/\G'.static::AFTER.'/u', $run, $after, 0, $end);
                $ends[] = $end + strlen($after[0] ?? '');
            }
        }
        return $ends;
    }

    /**
     * The offset after $limit words.
     *
     * @return array{0: int, 1: int} the byte offset and the words counted
     */
    protected function wordsOffset(string $text, int $limit): array
    {
        $counted = 0;
        // text of a language written without spaces
        $unspaced = '\p{P}*['.static::NO_SPACES.']['.static::NO_SPACES.'\p{M}\p{P}]*+';
        $spaced = '[^\s'.static::NO_SPACES.']++'; // any other text up to a space
        // match each run of text (a group overflows PCRE's JIT stack)
        preg_match_all("/{$unspaced}|{$spaced}/u", $text, $matches, \PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$run, $offset]) {
            foreach ($this->wordEnds($run) as $end) {
                if (++$counted === $limit) {
                    return [$offset + $end, $counted];
                }
            }
        }
        return [strlen($text), $counted];
    }
}
