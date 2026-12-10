<?php

use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Modules\Html\HtmlParser;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeText;

uses()->group('plugin');

/*
 * The text sanitizers (text, text-multiline, text-plain, text-html): what they make of tags,
 * entities, brackets and raw-text elements, and what reaches a page rendered from their value.
 */

/*
 * A text sanitizer reads its value once, as wp_kses() reads HTML: a tag that was typed is removed
 * or kept by its key, and a tag that was typed as entities is text, however many times it was encoded.
 */

function encodedTimes(string $value, int $times, string $entities = 'named'): string
{
    $encoded = [ // order is intentional: the ampersand first
        'decimal' => ['&' => '&#38;', '"' => '&#34;', '<' => '&#60;', '>' => '&#62;'],
        'hex' => ['&' => '&#x26;', '"' => '&#x22;', '<' => '&#x3c;', '>' => '&#x3e;'],
        'named' => ['&' => '&amp;', '"' => '&quot;', '<' => '&lt;', '>' => '&gt;'],
    ];
    for ($i = 0; $i < $times; ++$i) {
        $value = strtr($value, $encoded[$entities]);
    }
    return $value;
}

test('the parser removes every comment and leaves an unclosed one', function () {
    $without = fn (string $value) => (new HtmlParser($value))->withoutHtmlComments();

    expect($without('a <!-- wp:paragraph --> b'))->toBe('a  b')
        ->and($without('<!-- a <!-- b --> c -->'))->toBe(' c -->') // a comment ends at the first -->, as a browser reads it
        ->and($without('a <!-- b'))->toBe('a <!-- b')
        ->and($without('<!---->'))->toBe('')
        ->and($without('<!-->'))->toBe('<!-->') // too short to close
        ->and($without('There are no reviews yet.'))->toBe('There are no reviews yet.');

    $times = [];
    foreach ([16, 32, 64, 128, 256] as $kb) {
        $value = str_repeat('<!<!---->-- wp:paragraph -->', intdiv($kb * 1024, 28));
        $best = INF;
        for ($run = 0; $run < 3; ++$run) {
            $start = hrtime(true);
            $without($value);
            $best = min($best, hrtime(true) - $start);
        }
        $times[] = $best;
    }
    $ratios = [];
    for ($i = 1; $i < count($times); ++$i) {
        $ratios[] = $times[$i] / max(1, $times[$i - 1]);
    }
    sort($ratios);
    expect($ratios[intdiv(count($ratios), 2)])->toBeLessThan(3); // the median doubling ratio of a linear scan
});

test('a tag typed as entities is text, however many times it was encoded', function (string $sanitizer, string $entities, int $times) {
    $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => $sanitizer]))->run()['v'];
    $typed = 'One <em class="two">three</em> <img src="four.png"> five';

    $written = $sanitize(encodedTimes($typed, $times, $entities));

    expect($written)->not->toContain('<img')
        ->and($sanitize($written))->not->toContain('<img');
    expect(Text::normalize($written))->not->toContain('<img'); // with excerpts off
    expect(Text::excerpt($written, 2))->not->toContain('<img'); // with excerpts on
    if (str_starts_with($sanitizer, 'text-')) {
        expect($sanitize($written))->toBe($written); // a text or text:multiline value loses one layer on each pass
    }
    if ($times > 0) {
        expect($written)->not->toContain('<em');
    }
    if ($times > 0 && str_starts_with($sanitizer, 'text-')) {
        $read = $written;
        for ($i = 0; $i < $times; ++$i) {
            $read = html_entity_decode($read, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        expect($read)->toBe($typed); // no word is lost
    }
})->with(['text', 'text:multiline', 'text-plain', 'text-html', 'text-html:a'])->with(['decimal', 'hex', 'named'])->with(range(0, 8));

test('a tag written inside another tag leaves nothing for a second pass', function (string $sanitizer) {
    $method = GeminiLabs\SiteReviews\Helper::buildMethodName('sanitize', $sanitizer);
    $value = 'One <strong cl<em>ass="two">three</strong> <img sr<img src="x">c=four.png> five';

    $written = glsr(Sanitizer::class)->$method($value);

    expect(glsr(Sanitizer::class)->$method($written))->toBe($written);
    expect($written)->not->toContain('<img');
})->with(['text', 'text-html', 'text:multiline']);

test('text is characters and text-html is encoded for an HTML document', function (string $value, string $text, string $html) {
    expect(glsr(Sanitizer::class)->sanitizeText($value))->toBe($text);
    expect(glsr(Sanitizer::class)->sanitizeText($value, 'multiline'))->toBe($text);
    expect(glsr(Sanitizer::class)->sanitizeTextHtml($value))->toBe($html);
})->with([
    'an ampersand' => ['AT&T', 'AT&T', 'AT&amp;T'],
    'an encoded ampersand' => ['Tom &amp; Jerry', 'Tom & Jerry', 'Tom &amp; Jerry'],
    'a less-than sign' => ['3 < 4', '3 < 4', '3 &lt; 4'],
    'an apostrophe' => ['It&#8217;s fine', 'It’s fine', 'It&#8217;s fine'], // a typed reference stays as it was typed
    'a quote' => ['She said "hi"', 'She said "hi"', 'She said "hi"'],
    'a tag' => ['Use <b>bold</b>', 'Use bold', 'Use bold'],
]);

test('text encoded more often than text ever is comes back as text with no tag', function () {
    $value = encodedTimes('One <em>two</em>', 40, 'decimal');

    $sanitized = glsr(Sanitizer::class)->sanitizeText($value, 'multiline');

    expect($sanitized)->not->toContain('<');
    expect(Text::normalize($sanitized))->not->toContain('<em');
});

/*
 * A less-than sign that starts no tag is text, as a browser reads it; wp_kses() reads the sign,
 * a gap and a tag name as the tag.
 */
dataset('a tag with a gap after its bracket', [
    'a space' => ['One < em class="two">three</em> four'],
    'a tab' => ["One <\tem class=\"two\">three</em> four"],
    'a line break' => ["One <\nem class=\"two\">three</em> four"],
]);

test('plain text holds no tag when one is written with a gap after its bracket', function (string $sanitizer, string $value) {
    $method = GeminiLabs\SiteReviews\Helper::buildMethodName('sanitize', $sanitizer);

    $written = glsr(Sanitizer::class)->$method($value);
    $read = glsr(Sanitizer::class)->$method($written);

    foreach ([$written, $read] as $text) {
        expect(Text::normalize($text))->not->toContain('<em'); // with excerpts off
        expect(Text::paragraphs($text))->not->toContain('<em');
        expect(Text::excerpt($text, 2))->not->toContain('<em'); // with excerpts on
    }
})->with(['text', 'text:multiline'])->with('a tag with a gap after its bracket');

test('a sanitizer that keeps tags makes none from a bracket with a gap after it', function (string $sanitizer, string $value) {
    $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => $sanitizer]))->run()['v'];

    $written = $sanitize($value);
    $read = $sanitize($written);

    expect($written)->not->toContain('<em');
    expect($read)->toBe($written);
    expect(Text::normalize($read))->not->toContain('<em');
})->with(['text-html:a,em,mark,strong'])->with('a tag with a gap after its bracket');

/*
 * The gate: whatever a visitor types, in any mix of brackets, entities, quotes and attribute names,
 * a sanitizer's value and the page it is rendered on hold no element the sanitizer does not allow.
 * The strings are random but seeded, so a failure is reproducible.
 */
test('random hostile text leaves no element on the page that the sanitizer does not allow', function (string $sanitizer, string $allowed) {
    $allowedTags = '' === $allowed ? [] : explode(',', $allowed);
    $key = '' === $allowed ? $sanitizer : "{$sanitizer}:{$allowed}";
    $parts = ['<', '>', '&', '&lt;', '&gt;', '&amp;', '&#60;', '&#x3c;', '&#38;', '&#108;', 't;', 'l', 'em', '/em', '<em>', '</em>', '<i>', 'strong', 'script', '<script>', '</script>', '<title>', '</title>', 'img src=x onerror', 'a href', '<a href="x">', '</a>', 'javascript:alert(1)', '"', "'", '=', ' ', '/', '!--', '-->', 'word', '<b>', 'x', '<a href="https://x.com" title="', '">', ';', '#', 'amp;', 'lt;', 'copy;', '&&#35;', '0000000060;', '&#x00003c;', '&a', 'mp;', '&&#109;', 'p;', '&#12;', '&#13;', '&lt', '&#60', '<!', '<!a', '<?', '[caption]', '&#91;caption&#93;'];
    $wrapper = ['br', 'p', 'span']; // what Text::paragraphs() and Text::excerpt() wrap the text in
    $allowedNames = array_merge($wrapper, $allowedTags);
    $entities = ['&' => '&amp;', '<' => '&lt;', '>' => '&gt;'];
    mt_srand(2026);
    for ($i = 0; $i < 2000; ++$i) {
        $typed = '';
        for ($j = mt_rand(2, 10); $j > 0; --$j) {
            $typed .= $parts[mt_rand(0, count($parts) - 1)];
        }
        $value = (new Sanitizer(['v' => $typed], ['v' => $key]))->run()['v'];
        $page = Text::paragraphs($value, $allowedTags).Text::excerpt($value, 3, true, $allowedTags);
        $subject = str_starts_with($sanitizer, 'text-') ? $value.' '.$page : $page; // a text value is characters, not HTML
        expect(elementsNotAllowed($subject, $allowedNames))->toBe([], "typed [{$typed}] became [{$value}] and rendered [{$page}]");
        expect(elementsNotAllowed('<p>'.do_shortcode($value).'</p>', $allowedNames))->toBe([], "a shortcode made a tag of [{$value}]");
        $again = (new Sanitizer(['v' => $value], ['v' => $key]))->run()['v'];
        if (str_starts_with($sanitizer, 'text-')) {
            expect($again)->toBe($value, "a second pass changed [{$typed}]")
                ->and(str_contains((string) preg_replace('~</?(?:a|em|mark|strong)(?: [^<>]*)?>~', '', $value), '<'))->toBeFalse("a bracket is left in [{$value}]");
        } else { // a text value loses a layer on each pass until none is left, and is safe on every pass
            $third = (new Sanitizer(['v' => $again], ['v' => $key]))->run()['v'];
            expect((new Sanitizer(['v' => $third], ['v' => $key]))->run()['v'])->toBe($third, "a third pass left [{$typed}] changing")
                ->and(elementsNotAllowed("<p>{$again}</p><p>{$third}</p>", ['p']))->toBe([], "a later pass made a tag of [{$typed}]");
        }
        $encoded = strtr(strtr($typed, $entities), $entities); // the brackets and ampersands, encoded twice
        $deep = (new Sanitizer(['v' => $encoded], ['v' => $key]))->run()['v'];
        expect(elementsNotAllowed($deep.' '.Text::paragraphs($deep, $allowedTags), $wrapper))->toBe([], "typed [{$encoded}] became [{$deep}]"); // a tag typed as entities is text
        if (!str_starts_with($sanitizer, 'text-')) {
            expect(elementsNotAllowed("<p>{$value}</p><span>", ['p', 'span']))->toBe([], "the text value [{$value}] is not safe as it is"); // printed with no escaping
        }
    }
})->with([
    'text' => ['text', ''],
    'text:multiline' => ['text:multiline', ''],
    'text-plain' => ['text-plain', ''],
    'text-html' => ['text-html', 'a,em,mark,strong'],
]);

/**
 * The elements of $html a browser would run or that the sanitizer does not allow: a tag outside
 * $allowedNames, an event attribute, a link to a script.
 */
function elementsNotAllowed(string $html, array $allowedNames): array
{
    $found = [];
    $tags = new WP_HTML_Tag_Processor($html);
    while ($tags->next_tag()) {
        $name = strtolower((string) $tags->get_tag());
        if (!in_array($name, $allowedNames, true)) {
            $found[] = $name;
        }
        foreach ($tags->get_attribute_names_with_prefix('on') ?? [] as $attribute) {
            $found[] = "{$name}[{$attribute}]";
        }
        $href = (string) $tags->get_attribute('href');
        if ('' !== $href && $href !== wp_kses_bad_protocol($href, wp_allowed_protocols())) {
            $found[] = "{$name}[href={$href}]";
        }
    }
    return $found;
}

test('text-html keeps em, mark and strong and the tags its key names', function () {
    $value = 'One <em>two</em> <mark>three</mark> <strong>four</strong> <a href="https://x.com">five</a> <b>six</b> and 3 < 4';

    expect(glsr(Sanitizer::class)->sanitizeTextHtml($value))->toBe('One <em>two</em> <mark>three</mark> <strong>four</strong> five six and 3 &lt; 4')
        ->and(glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a'))->toBe('One <em>two</em> <mark>three</mark> <strong>four</strong> <a href="https://x.com">five</a> six and 3 &lt; 4')
        ->and(glsr(Sanitizer::class)->sanitizeTextHtml($value, 'b'))->toBe('One <em>two</em> <mark>three</mark> <strong>four</strong> five <b>six</b> and 3 &lt; 4')
        ->and(glsr(Sanitizer::class)->sanitizeTextPlain($value))->toBe('One two three four five six and 3 &lt; 4');
});

test('a control character is removed before a tag is looked for', function () {
    // wp_kses() removes a control character before it looks for a tag, and so does the sanitizer.
    $value = "One <\x0Bem class=\"two\">three</em> four";

    expect(glsr(Sanitizer::class)->sanitizeText($value))->toBe('One three four')
        ->and(glsr(Sanitizer::class)->sanitizeText($value, 'multiline'))->toBe('One three four')
        ->and(glsr(Sanitizer::class)->sanitizeTextHtml($value, 'em'))->toBe('One <em>three</em> four')
        ->and(Text::normalize(glsr(Sanitizer::class)->sanitizeText($value, 'multiline')))->not->toContain('<em');
});

test('a tag typed as entities stays text, and so do the halves two dropped tags leave', function () {
    $sanitize = fn (string $value) => glsr(Sanitizer::class)->sanitizeTextPlain($value);

    expect($sanitize('a &lt;b&gt; c, I &lt;3 it, Tom &amp;amp; Jerry'))->toBe('a &lt;b&gt; c, I &lt;3 it, Tom &amp;amp; Jerry')
        ->and($sanitize('&lt;img src=x onerror=alert(1)&gt;'))->toBe('&lt;img src=x onerror=alert(1)&gt;')
        ->and($sanitize('&amp;lt;img src=x onerror=alert(1)&amp;gt;'))->toBe('&amp;lt;img src=x onerror=alert(1)&amp;gt;')
        ->and($sanitize('<<b>img src=x onerror=alert(1)>'))->toBe('&lt;img src=x onerror=alert(1)&gt;')
        ->and($sanitize('x<<b>title>rest of the review'))->toBe('x&lt;title&gt;rest of the review');
    foreach (['&lt;img src=x onerror=alert(1)&gt;', '<<b>img src=x onerror=alert(1)>', 'x<<b>textarea>mid<<b>/textarea>end'] as $typed) {
        $page = Text::paragraphs($sanitize($typed)).Text::excerpt($sanitize($typed), 2);
        expect(elementsNotAllowed($page, ['p', 'span']))->toBe([], $typed);
    }
});

test('a reference without a semicolon is text in a value that reads as text', function () {
    $value = '?a=1&region=us&copy=2&param=x&section=3, R&D and AT&T, &copy; 2026';

    expect(glsr(Sanitizer::class)->sanitizeText($value))->toBe('?a=1&region=us&copy=2&param=x&section=3, R&D and AT&T, © 2026')
        ->and(glsr(Sanitizer::class)->sanitizeTextPlain($value))->toBe('?a=1&amp;region=us&amp;copy=2&amp;param=x&amp;section=3, R&amp;D and AT&amp;T, &copy; 2026') // a typed reference stays as it was typed
        ->and(Text::paragraphs(glsr(Sanitizer::class)->sanitizeTextPlain($value)))->toContain('region=us&#38;copy=2');
    foreach ([
        '?q=a&lt=4&gt=1',
        '?a=1&section=2&gtin=123',
        '?a=1&quote=2&quot=3',
        '?a=1&amp=2',
        '?a=1&#39=2',
        '5 &lt 6 and 7 &gt 3',
        'See ticket &#123 for details',
        'Fixed &#150 thanks',
    ] as $typed) {
        expect(glsr(Sanitizer::class)->sanitizeText($typed))->toBe($typed)
            ->and(glsr(Sanitizer::class)->sanitizeText($typed, 'multiline'))->toBe($typed);
    }
    expect(glsr(Sanitizer::class)->sanitizeText('New review: &quot;Great&quot shop &amp more'))->toBe('New review: "Great&quot shop &amp more'); // the reference with its semicolon is decoded, as every typed entity is
});

/*
 * A text value is characters. It may be printed as it is: no < in it starts a tag.
 */
test('a text value printed as it is holds no tag, saved once or twice', function (string $sanitizer) {
    $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => $sanitizer]))->run()['v'];
    foreach ([
        '&ltimg src=x onerror=alert(1)&gt',
        '&#60svg onload=alert(1)&#62',
        '&#x3cimg src=x onerror=alert(1)&#x3e',
        '&lt;img src=x onerror=alert(1)&gt;',
        '&amp;lt;img src=x onerror=alert(1)&amp;gt;',
        'M j, Y < b >x< /b >',
        "x <\timg src=x> y",
        '<[caption]img src=x onerror=alert(1)>',
        '&lt;[caption]img src=x onerror=alert(1)&gt;',
        '<&#91;caption&#93;img src=x onerror=alert(1)>',
        '<[[caption]]img src=x onerror=alert(1)>',
        '<<[caption]img src=x onerror=alert(1)>',
    ] as $typed) {
        $written = $sanitize($typed);
        expect(elementsNotAllowed("<p>{$written}</p>", ['p']))->toBe([], $typed)
            ->and(elementsNotAllowed('<p>'.do_shortcode($written).'</p>', ['p']))->toBe([], "{$typed}, with its shortcodes run")
            ->and(elementsNotAllowed('<p>'.do_shortcode(do_shortcode($written)).'</p>', ['p']))->toBe([], "{$typed}, with its shortcodes run twice")
            ->and(elementsNotAllowed('<p>'.$sanitize($written).'</p>', ['p']))->toBe([], $typed);
    }
})->with(['text', 'text:multiline']);

test('a line break typed as a reference is a line break, so a key of one line gives one line', function (string $reference) {
    $sanitize = fn (string $key, string $text) => (new Sanitizer(['v' => $text], ['v' => $key]))->run()['v'];

    expect($sanitize('text', "a{$reference}b"))->toBe('a b')
        ->and($sanitize('text-plain', "a{$reference}b"))->toBe('a b')
        ->and($sanitize('text-plain', $reference))->toBe('')
        ->and($sanitize('text:multiline', "a{$reference}b"))->toBe("a\n\nb") // every line break is a paragraph
        ->and($sanitize('text-plain:multiline', "a{$reference}b"))->toBe("a\n\nb")
        ->and($sanitize('text-html:a', "a{$reference}b"))->toBe("a\nb")
        ->and($sanitize('text-plain', "x <{$reference}img src=x onerror=alert(1)> y"))->toBe('x &lt; img src=x onerror=alert(1)&gt; y');
})->with(['&#10;', '&#13;', '&#010;', '&#x0A;', '&#xd;', '&#X0D;']);

test('a text value keeps a bracket that starts no tag', function (string $sanitizer) {
    $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => $sanitizer]))->run()['v'];

    expect($sanitize('I <3 it, 5 < 6 and x > y'))->toBe('I <3 it, 5 < 6 and x > y')
        ->and($sanitize('5 < 6 and 7 > 3'))->toBe('5 < 6 and 7 > 3')
        ->and($sanitize('Wait <= 5s'))->toBe('Wait <= 5s')
        ->and($sanitize('a < b'))->toBe('a < b')
        ->and($sanitize('<< Back to reviews >>'))->toBe('<< Back to reviews >>');
})->with(['text', 'text:multiline']);

test('a text value past the regex limit is cut to the ceiling before the parse, without a PCRE error, and keeps its property', function () {
    foreach ([
        '<'.str_repeat(' ', 1200000).'timg src=x onerror=alert(1)&gt',
        '&lt'.str_repeat(' ', 1200000).'timg src=x onerror=alert(1)&gt',
        'a <'.str_repeat("\u{A0}", 400000).'b>',
        'a <'.str_repeat("\u{A0}", 9000).'b>', // within the ceiling, the bracket and its run stay text
    ] as $typed) {
        $written = glsr(Sanitizer::class)->sanitizeText($typed, 'multiline');
        expect(preg_last_error())->toBe(PREG_NO_ERROR)
            ->and(mb_strlen($written))->toBeLessThanOrEqual(SanitizeText::MAX_LENGTH_MULTILINE)
            ->and(elementsNotAllowed("<p>{$written}</p>", ['p']))->toBe([]);
    }
    expect(glsr(Sanitizer::class)->sanitizeText('a <'.str_repeat("\u{A0}", 9000).'b>', 'multiline'))->toEndWith('b>');
});

test('the second read of a text value grows linearly with the value', function () {
    $shapes = [
        '&ltimg ', '&amp;ltimg ', '&ampcopy ', '&copy ', '&amp', 'Tom & Jerry ', 'a & b && c ', 'a < b > c ', 'a <[x]b ', '<b>x</b> ',
        '&'.str_repeat('amp;', 9).'lt', '&'.str_repeat('amp;', 11).'ltimg ',
    ];
    foreach ($shapes as $shape) {
        $times = [];
        foreach ([32, 64, 128, 256] as $kb) {
            $value = str_repeat($shape, intdiv($kb * 1024, strlen($shape)));
            $best = INF;
            for ($run = 0; $run < 2; ++$run) {
                $start = hrtime(true);
                glsr(Sanitizer::class)->sanitizeText($value);
                $best = min($best, hrtime(true) - $start);
            }
            $times[] = $best;
        }
        $ratios = [];
        for ($i = 1; $i < count($times); ++$i) {
            $ratios[] = $times[$i] / max(1, $times[$i - 1]);
        }
        sort($ratios);
        expect($ratios[intdiv(count($ratios), 2)])->toBeLessThan(2.5, $shape); // the median doubling ratio
    }
});

test('a tag that never ends goes with the text after it, and a bracket that starts no tag is text', function (string $value, string $plain, string $text) {
    expect(glsr(Sanitizer::class)->sanitizeTextPlain($value))->toBe(htmlspecialchars($plain, ENT_NOQUOTES, 'UTF-8'))
        ->and(html_entity_decode(glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a'), ENT_QUOTES, 'UTF-8'))->toBe($plain)
        ->and(glsr(Sanitizer::class)->sanitizeText($value))->toBe($text); // a text value may be printed as it is
})->with([
    'a comparison' => ['price<expected by far', 'price', 'price'],
    'a tag name' => ['a<b then c', 'a', 'a'],
    'a broken heart' => ['this gave me a </3 moment, sadly', 'this gave me a </3 moment, sadly', 'this gave me a /3 moment, sadly'],
    'a heart' => ['I <3 it, 5 < 6', 'I <3 it, 5 < 6', 'I <3 it, 5 < 6'],
    'a comment' => ['hello <!-- open', 'hello <!-- open', 'hello !-- open'],
    'a link' => ['hello <a href="x', 'hello', 'hello'],
    'a tag before it' => ['x<y and <b>bold</b> then <em x', 'xbold then', 'xbold then'], // <y and <b> is one tag
]);

test('an element whose content a browser reads as text goes with its content', function (string $name) {
    $sanitizer = glsr(Sanitizer::class);

    expect($sanitizer->sanitizeText("before <{$name}> after"))->toBe('before')
        ->and($sanitizer->sanitizeText("<{$name}>alert(1)</{$name}>after"))->toBe('after')
        ->and($sanitizer->sanitizeTextPlain("<{$name}><img src=x onerror=alert(1)></{$name}> word"))->toBe('word')
        ->and($sanitizer->sanitizeTextHtml("<{$name}>x</{$name}> <em>word</em>", $name))->toBe('<em>word</em>'); // a key can't name it
})->with(['iframe', 'noembed', 'noframes', 'script', 'style', 'textarea', 'title', 'xmp']);

test('a plaintext element leaves no tag', function () {
    $sanitizer = glsr(Sanitizer::class);

    // WordPress 7.2 writes what follows the tag as text and WordPress 7.1 removes the tags
    expect($sanitizer->sanitizeText('before <plaintext> after'))->not->toContain('<')
        ->and($sanitizer->sanitizeText('<plaintext>alert(1)</plaintext>after'))->not->toContain('<')
        ->and($sanitizer->sanitizeTextPlain('<plaintext><img src=x onerror=alert(1)></plaintext> word'))->not->toContain('<')
        ->and($sanitizer->sanitizeTextHtml('<plaintext>x</plaintext> <em onclick="x()">word</em>', 'plaintext'))->not->toContain('<plaintext')
        ->and($sanitizer->sanitizeTextHtml('<plaintext>x</plaintext> <em onclick="x()">word</em>', 'plaintext'))->not->toContain('<em onclick');
});

test('a quote entity inside an attribute value stays inside it', function () {
    $sanitize = fn (string $text) => glsr(Sanitizer::class)->sanitizeTextHtml($text, 'a');

    expect($sanitize('<a href="https://x.com/?q=&quot;v&quot;" title="a&quot;b">y</a>'))->toBe('<a href="https://x.com/?q=&quot;v&quot;" title="a&quot;b">y</a>')
        ->and($sanitize($sanitize('<a title=\'a"b\' href="x">y</a>')))->toBe($sanitize('<a title=\'a"b\' href="x">y</a>'))
        ->and($sanitize('<a href="x" title="a&quot; onclick=&quot;alert(1)">y</a>'))->toBe('<a href="x" title="a&quot; onclick=&quot;alert(1)">y</a>'); // one attribute, as a browser reads it
});

test('an unfinished tag that starts with a raw-text element name goes with the text after it', function () {
    expect(glsr(Sanitizer::class)->sanitizeTextPlain('the <title of the book, I like this <style'))->toBe('the')
        ->and(glsr(Sanitizer::class)->sanitizeText('the &lt;title of the book'))->toBe('the title of the book');
});

test('a markup declaration is removed, and one that is not closed is text', function (string $typed, string $plain, string $text) {
    $sanitizer = glsr(Sanitizer::class);

    expect($sanitizer->sanitizeTextPlain($typed))->toBe($plain)
        ->and($sanitizer->sanitizeTextPlain($plain))->toBe($plain)
        ->and(preg_replace('/ +/', ' ', $sanitizer->sanitizeTextHtml($typed, 'a')))->toBe($plain) // html keeps the spaces around it
        ->and($sanitizer->sanitizeText($typed))->toBe($text);
})->with([
    'a typed word' => ['I <!love> it', 'I it', 'I it'],
    'a doctype' => ['<!doctype html>Nice', 'Nice', 'Nice'],
    'a doctype in capitals' => ['<!DOCTYPE html>Nice', 'Nice', 'Nice'],
    'a section' => ['<![CDATA[x]]> y', 'y', 'y'],
    'a comment end in it' => ['<!a--><img src=x>', '', ''],
    'halves a removed comment leaves' => ['x<<!-- c -->!a b>y', 'xy', 'xy'],
    'halves a removed declaration leaves' => ['x<<!a>!b>y', 'x&lt;!b&gt;y', 'x!b>y'],
    'halves of a tag' => ['<<!a>img src=x onerror=alert(1)>y', 'y', 'y'],
    'not closed' => ['I <!love it', 'I &lt;!love it', 'I !love it'],
    'not closed before a tag' => ['a <!b <i>c</i> d', 'a &lt;!b c d', 'a !b c d'],
    'a comment that is not closed' => ['a <!-- b > c', 'a &lt;!-- b &gt; c', 'a !-- b > c'],
]);

/*
 * wp_kses() ends a tag at the first bracket, one in an attribute too. The link is broken, never unsafe.
 */
test('a bracket in an attribute of a link breaks the link and makes no tag', function (string $typed) {
    $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => 'text-html:a']))->run()['v'];
    $written = $sanitize($typed);

    expect(elementsNotAllowed($written, ['a']))->toBe([])
        ->and(elementsNotAllowed(Text::paragraphs($written, ['a']), ['a', 'p']))->toBe([])
        ->and($sanitize($written))->toBe($written);
})->with([
    'a > in a title' => ['<a href="https://x.com" title="a > b">l</a>'],
    'a tag in a title' => ['<a title="<img src=x onerror=alert(1)>" href="https://x.com">l</a>'],
    'a script in a title' => ["<a title='><script>alert(1)</script>' href=https://x.com>l</a>"],
    'a raw-text element name in an address' => ['<a href="https://x.com/?q=<title>" title="use <textarea> here">y</a>'],
]);

test('a value longer than its key keeps is cut before it is read', function () {
    $sanitizer = glsr(Sanitizer::class);
    $long = str_repeat('é', 30000);

    expect(mb_strlen($sanitizer->sanitizeText($long), 'UTF-8'))->toBe(1000)
        ->and(mb_strlen($sanitizer->sanitizeText($long, 'multiline'), 'UTF-8'))->toBe(10000)
        ->and(mb_strlen($sanitizer->sanitizeTextPlain($long), 'UTF-8'))->toBe(20000)
        ->and(mb_strlen($sanitizer->sanitizeTextHtml($long, 'a'), 'UTF-8'))->toBe(20000)
        ->and($sanitizer->sanitizeTextPlain(str_repeat('a', 20000)))->toBe(str_repeat('a', 20000)); // a value at the ceiling is kept whole

    $nested = str_repeat('<em>', 50000).str_repeat('<strong>', 50000).str_repeat('</em>', 50000);
    $started = microtime(true);
    $written = $sanitizer->sanitizeTextHtml($nested);
    expect(substr_count($written, '<em>'))->toBe(5000) // the first 20,000 characters
        ->and(substr_count($written, '</em>'))->toBe(5000) // every tag closed
        ->and(microtime(true) - $started)->toBeLessThan(5.0);
    // past the ceiling the layers are cut, and what is left is text with no tag
    $chain = '&'.str_repeat('amp;', 24999);
    $cut = glsr(Sanitizer::class)->sanitizeTextHtml("One {$chain}lt;em{$chain}gt;two");
    expect($cut)->toStartWith('One &amp;')
        ->and(elementsNotAllowed($cut, []))->toBe([]);
});

test('an invisible character inside a tag name makes it text, as a browser reads it', function (string $value) {
    $plain = glsr(Sanitizer::class)->sanitizeTextPlain($value);
    $page = Text::paragraphs($plain);

    expect(elementsNotAllowed($page, ['p']))->toBe([])
        ->and($page)->toContain('alert(1)') // the words stay, as text
        ->and(glsr(Sanitizer::class)->sanitizeTextPlain($plain))->toBe($plain);
})->with([
    'a zero-width space' => ["<scr\u{200B}ipt>alert(1)</scr\u{200B}ipt>"],
    'a soft hyphen' => ["<scr\u{00AD}ipt>alert(1)</scr\u{00AD}ipt>"],
    'a non-breaking space before the attributes' => ["<img\u{00A0}src=x onerror=alert(1)>alert(1)"],
    'a right-to-left override' => ["\u{202E}<img src=x onerror=alert(1)>alert(1)"],
]);

test('a line separator is a line break in multiline text and text in a single line', function () {
    expect(glsr(Sanitizer::class)->sanitizeText("one\u{2028}two\u{2029}three", 'multiline'))->toBe("one\n\ntwo\n\nthree")
        ->and(glsr(Sanitizer::class)->sanitizeText("one\u{2028}two"))->toBe('one two')
        ->and(glsr(Sanitizer::class)->sanitizeTextPlain("one\u{2028}two"))->toBe('one two')
        ->and(glsr(Sanitizer::class)->sanitizeTextPlain("one\u{2028}two\r\nthree", 'multiline'))->toBe("one\n\ntwo\n\nthree");
});

test('text keeps a no-break space inside a value, removes one at either end, and makes one space of every other run of white space', function () {
    $sanitize = fn (string $value) => glsr(Sanitizer::class)->sanitizeText($value);
    foreach (["\u{A0}", "\u{202F}", "\u{2007}", "\u{3000}"] as $space) {
        expect($sanitize("a{$space}b"))->toBe("a{$space}b")
            ->and($sanitize("{$space}a b{$space}"))->toBe('a b')
            ->and(glsr(Sanitizer::class)->sanitizeTextPlain("{$space}a{$space}b{$space}"))->toBe("a{$space}b");
    }
    foreach ([" \t ", "\n\n", "\r\n", "\u{85}", "\u{2028}\u{2029}"] as $run) {
        expect($sanitize("a{$run}b"))->toBe('a b', bin2hex($run))
            ->and($sanitize("{$run}a{$run}"))->toBe('a', bin2hex($run));
    }
    expect($sanitize("a\x0B\fb"))->toBe('ab') // wp_kses_no_null() removes the two controls first
        ->and($sanitize('0'))->toBe('0');
});

test('a no-break space typed as a reference is the character, so plain text removes one at either end', function (string $reference) {
    $sanitize = fn (string $key, string $text) => (new Sanitizer(['v' => $text], ['v' => $key]))->run()['v'];

    expect($sanitize('text-plain', $reference))->toBe('')
        ->and($sanitize('text-plain', "{$reference}a{$reference}b{$reference}"))->toBe("a\u{A0}b")
        ->and($sanitize('text-plain:multiline', "{$reference}a{$reference}b{$reference}"))->toBe("a\u{A0}b")
        ->and($sanitize('text', "{$reference}a{$reference}b{$reference}"))->toBe("a\u{A0}b")
        ->and($sanitize('text-plain', '&amp;nbsp;'))->toBe('&amp;nbsp;'); // typed to be shown
})->with(['&nbsp;', '&#160;', '&#0160;', '&#xA0;', '&#x00a0;', '&#XA0;']);

test('a link keeps an unusual but harmless href and loses a harmful one, in every spelling', function (string $href, string $kept) {
    $sanitized = glsr(Sanitizer::class)->sanitizeTextHtml('<a href="'.$href.'" rel="nofollow noopener" target="_self">l</a>', 'a');

    expect($sanitized)->toBe('<a href="'.$kept.'" rel="nofollow noopener" target="_self">l</a>')
        ->and(glsr(Sanitizer::class)->sanitizeTextHtml($sanitized, 'a'))->toBe($sanitized);
})->with([
    'a line break inside' => ["https://x.com/a\nb", "https://x.com/a\nb"], // harmless inside a quoted value
    'a tab inside' => ["https://x.com/a\tb", "https://x.com/a\tb"],
    'a backslash in the scheme' => ['java\\script:alert(1)', 'alert(1)'], // wp_kses_bad_protocol() removes the scheme it does not know
    'a very long path' => ['https://x.com/'.str_repeat('a', 3000), 'https://x.com/'.str_repeat('a', 3000)],
    'an encoded scheme' => ['&#106;avascript:alert(1)', 'alert(1)'],
]);

test('a template tag or a shortcode inside a response is printed as text', function () {
    $response = glsr(Sanitizer::class)->sanitizeTextHtml('See {review_title} and {{ site_url }} and [site_reviews] here', 'a');
    $page = Text::paragraphs($response, ['a']);

    expect($response)->toBe('See {review_title} and {{ site_url }} and [site_reviews] here')
        ->and($page)->toContain('&#123;review_title&#125;') // a brace is encoded so no builder reads it as a tag
        ->and($page)->toContain('&#123;&#123; site_url &#125;&#125;')
        ->and($page)->toContain('&#091;site_reviews&#093;') // the shortcode shows as typed
        ->and(do_shortcode($page))->toBe($page)
        ->and($page)->not->toContain('glsr-review'); // the shortcode is not run
});

test('the tags a form label may hold keep their shape', function () {
    $label = '<ul><li>one <code>&lt;b&gt;</code></li><li>two<br>three <span class="x">four</span></li></ul><dl><dt>t</dt><dd>d</dd></dl><ol><li><a href="https://x.com">l</a></li></ol>';
    $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => 'text-html:a,br,code,em,li,mark,ol,span,strong,ul,dl,dt,dd']))->run()['v'];

    $sanitized = $sanitize($label);

    expect($sanitized)->toBe('<ul><li>one <code>&lt;b&gt;</code></li><li>two<br />three <span>four</span></li></ul><dl><dt>t</dt><dd>d</dd></dl><ol><li><a href="https://x.com">l</a></li></ol>') // a tag typed as entities is text; force_balance_tags() closes a void br
        ->and($sanitize($sanitized))->toBe($sanitized);
});

test('the allowed-html filter can widen the tags and the attributes, but never to an event attribute or a raw-text element', function () {
    $filter = function (array $allowedHtml): array {
        $allowedHtml['a']['onclick'] = true;
        $allowedHtml['em'] = ['onclick' => true, 'style' => true];
        $allowedHtml['iframe'] = ['src' => true];
        $allowedHtml['img'] = ['alt' => true, 'onerror' => true, 'src' => true];
        $allowedHtml['script'] = [];
        return $allowedHtml;
    };
    $value = '<img alt="a" class="c" onerror="alert(1)" src="x.png"> <em style="color:red;width:expression(alert(1))" onclick="x()">e</em> '
        .'<a href="https://x.com" onclick="x()">l</a> <iframe src="https://x.com"></iframe> <script>alert(2)</script> end';
    add_filter('site-reviews/sanitize/allowed-html', $filter);
    $sanitized = glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a');
    $page = Text::paragraphs($sanitized, ['a']);
    remove_filter('site-reviews/sanitize/allowed-html', $filter);

    expect($sanitized)->toBe('<img alt="a" src="x.png"/> <em style="color:red">e</em> <a href="https://x.com">l</a>   end')
        ->and($page)->not->toContain('onclick')
        ->and($page)->not->toContain('<script')
        ->and($page)->not->toContain('<iframe');
});

test('a value a review of the parser found unstable holds no tag, saved once or twice', function (string $value) {
    foreach (['text', 'text:multiline', 'text-plain', 'text-html:a'] as $key) {
        $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => $key]))->run()['v'];
        $allowed = 'text-html:a' === $key ? ['a', 'em', 'mark', 'strong'] : [];
        $written = $sanitize($value);
        expect(elementsNotAllowed($written, $allowed))->toBe([], $key)
            ->and(elementsNotAllowed($sanitize($written), $allowed))->toBe([], "{$key}, saved again");
        if (str_starts_with($key, 'text-')) {
            expect($sanitize($written))->toBe($written, $key); // a value encoded for a page is the same on a second pass
        }
    }
})->with([
    ['&&#35;0000000060;script&&#35;0000000062;alert(1)&&#35;0000000060;/script&&#35;0000000062;'], ['&&#35;x000000003c;img src=x onerror=alert(1)&&#35;x000000003e;'],
    ['&a&&#109;p;lt;script&a&&#109;p;gt;alert(1)&a&&#109;p;lt;/script&a&&#109;p;gt;'], ['<&#12;script>alert(1)</script>'], ['a&#12;b'], ['world<A/class rel=&#13;>'],
    ['<a title="x&&#113;uot>y" href="https://e.com">l</a>'], ['<a href="&nv&#1;lt;" title="&quo&#5;t;&g&#5;t;x">x</a>'], ['I<=&&<<&x"'], ['Rated 4 <'], ['<i>&#0060;'],
    ['We <em>think price<expected value'], ['<a href="https://x.com">a<b'], ['<<i>b <a href="https://x.com">l</a>'], ['<</em>img src=x onerror=alert(1)>'],
    ['&#60;</em>em>'], ['<</em>a href="https://evil.example">click'], ['&&#108;t;img src=x onerror=alert(1)&&#103;t; tail'], ['x &l<i>t;b&g<i>t; y'],
    ['x &a<i>mp; y'], ['x &co<i>py; y'], ['<a href="https://x.com" title="a</scr&#105;pt>b">y</a>'], ['<<<b>b>img src=x onerror=1>'], ['&<&<lt;img src=x>'],
]);

test('text keeps the words of an unknown element, not those of a script or a style, and shows an entity WordPress does not list as it was typed', function (string $value, string $text) {
    expect(glsr(Sanitizer::class)->sanitizeText($value, 'multiline'))->toBe($text);
})->with([
    'a longer tag name' => ['<script-x>hello</script>there', 'hellothere'],
    'an attribute-like name' => ['<style="x">hello</style>there', 'hellothere'],
    'a closing tag with attributes' => ['<style>body{display:none}</style x>visible', 'visible'],
    'a closing tag with a slash' => ['<script>alert(1)</script/>visible', 'visible'],
    'an element name inside a comment' => ['a <!-- <script> --> visible </script> b', 'a visible b'],
    'an entity kses does not list' => ['5&colon;30 &lpar;ok&rpar; &ast;', '5&colon;30 &lpar;ok&rpar; &ast;'],
    'an entity name in another case' => ['1 &Lt; 2 and R&Amp;D', '1 &Lt; 2 and R&Amp;D'],
    'an invalid byte' => ["A fine review \xE9 of the caf\xC3\xA9", "A fine review \u{FFFD} of the café"],
]);

test('a text value does not end with a bracket that the text printed after it could finish', function () {
    expect(glsr(Sanitizer::class)->sanitizeText('Rated 4 <'))->toBe('Rated 4')
        ->and(glsr(Sanitizer::class)->sanitizeText("Rated 4 < \n<", 'multiline'))->toBe('Rated 4')
        ->and(glsr(Sanitizer::class)->sanitizeTextPlain('Rated 4 <'))->toBe('Rated 4 &lt;');
});

test('an element closed out of order is closed after the elements opened inside it', function (string $value, string $html) {
    $key = glsr(GeminiLabs\SiteReviews\Defaults\FieldDefaults::class)->sanitize['description'];
    expect((new Sanitizer(['v' => $value], ['v' => $key]))->run()['v'])->toBe($html);
})->with([
    ['<span><ul>x</span>', '<span><ul>x</ul></span>'],
    ['<li><ol></li>', '<li><ol></ol></li>'],
    ['x<mark><dd></mark>', 'x<mark><dd></dd></mark>'],
    ['<em><strong>x</em></strong> y', '<em><strong>x</strong></em> y'],
    ['<em>a</strong>b</em>', '<em>ab</em>'],
]);

test('a long tag within the ceiling is read as one tag, and one past it is cut with what follows', function () {
    $tag = fn (int $quotes) => 'Before <b>bold</b> <i '.str_repeat('""', $quotes).'>after <script>alert(1)</script><em>two</em> &lt;u&gt;x&lt;/u&gt; <a href="https://e.com">link</a>';
    expect(glsr(Sanitizer::class)->sanitizeText($tag(400)))->toBe('Before bold after two u>x/u> link')
        ->and(glsr(Sanitizer::class)->sanitizeTextHtml($tag(9000), 'a'))->toBe('Before bold after <em>two</em> &lt;u&gt;x&lt;/u&gt; <a href="https://e.com">link</a>');
    $cut = glsr(Sanitizer::class)->sanitizeText($tag(999998)); // two megabytes, cut inside the tag
    expect($cut)->toStartWith('Before bold')
        ->and(mb_strlen($cut))->toBeLessThanOrEqual(SanitizeText::MAX_LENGTH)
        ->and(elementsNotAllowed("<p>{$cut}</p>", ['p']))->toBe([]);
});

test('a link keeps target only from the four keywords and never a rel with opener, and a line break in an attribute is stable', function () {
    $sanitize = fn (string $value) => glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a');

    foreach (['_blank', '_parent', '_self', '_top'] as $target) {
        expect($sanitize("<a href=\"https://x.com\" target=\"{$target}\">l</a>"))->toBe("<a href=\"https://x.com\" target=\"{$target}\">l</a>");
    }
    expect($sanitize('<a href="https://x.com" target="x">l</a>'))->toBe('<a href="https://x.com">l</a>')
        ->and($sanitize('<a href="https://x.com" target="_blank opener">l</a>'))->toBe('<a href="https://x.com">l</a>')
        ->and($sanitize('<a href="https://x.com" rel="noopener nofollow">l</a>'))->toBe('<a href="https://x.com" rel="noopener nofollow">l</a>')
        ->and($sanitize('<a href="https://x.com" rel="noopener opener">l</a>'))->toBe('<a href="https://x.com">l</a>')
        ->and($sanitize('<a href="https://x.com" rel=" OPENER ">l</a>'))->toBe('<a href="https://x.com">l</a>')
        ->and($sanitize('<a href="https://x.com" rel="&#111;pener">l</a>'))->toBe('<a href="https://x.com">l</a>');
    expect(Text::paragraphs('<a href="https://x.com" rel="opener" target="_new">l</a>', ['a']))->not->toContain('opener')
        ->and(Text::paragraphs('<a href="https://x.com" rel="opener" target="_new">l</a>', ['a']))->not->toContain('_new');

    $written = $sanitize("<a href=\"https://x.com\" title=\"a&#13;b\r\nc\rd\">l</a>");
    expect($sanitize($written))->toBe($written)
        ->and($written)->not->toContain("\r")
        ->and($written)->not->toContain('&#13;');
});

test('the allowed-html filter may give an attribute the rules wp_kses() reads', function () {
    $allowed = [
        'a' => ['href' => ['required' => true], 'title' => ['maxlen' => 3]],
        'em' => ['class' => ['values' => ['x', 'y']]],
    ];
    $filter = fn () => $allowed;
    $values = [
        '<a href="https://x.com" title="abc">l</a>',
        '<a href="https://x.com" title="abcd">l</a>',
        '<a title="abc">l</a>',
        '<a href="https://x.com" title="&#97;bcd">l</a>',
        '<em class="x">e</em> <em class="y">e</em> <em class="z">e</em> <em class="x y">e</em>',
    ];
    add_filter('site-reviews/sanitize/allowed-html', $filter);
    $sanitized = array_map(fn (string $value) => glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a'), $values);
    remove_filter('site-reviews/sanitize/allowed-html', $filter);

    expect($sanitized)->toBe([
        '<a href="https://x.com" title="abc">l</a>',
        '<a href="https://x.com">l</a>',
        '<a>l</a>', // as wp_kses_attr() leaves a tag whose required attribute is missing
        '<a href="https://x.com">l</a>', // the length of what a browser reads
        '<em class="x">e</em> <em class="y">e</em> <em>e</em> <em>e</em>',
    ])->and($sanitized)->toBe(array_map(fn (string $value) => wp_kses($value, $allowed), $values));
});

test('a link with an ampersand in its address keeps it, and a link typed as entities is text', function () {
    $sanitize = fn (string $key, string $text) => (new Sanitizer(['v' => $text], ['v' => $key]))->run()['v'];
    $typed = 'See <a href=https://x.com/?a=1&b=2&amp;c=3 title=T&amp;C>the terms</a> & more';

    expect($sanitize('text-html:a', $typed))->toBe('See <a href="https://x.com/?a=1&amp;b=2&amp;c=3" title="T&amp;C">the terms</a> &amp; more')
        ->and($sanitize('text-html', $typed))->toBe('See the terms &amp; more')
        ->and($sanitize('text-plain', $typed))->toBe('See the terms &amp; more')
        ->and($sanitize('text', $typed))->toBe('See the terms & more');
    foreach (range(1, 6) as $times) {
        expect($sanitize('text-html:a', encodedTimes($typed, $times)))->not->toContain('<a');
    }
});

/*
 * The allowed-html filter adds only what WordPress lets an author post (wp_kses_allowed_html('post')),
 * and never an event attribute, a meta tag or an element whose content a browser reads as text.
 */
test('the allowed-html filter adds no tag and no attribute outside the post list of WordPress', function () {
    $widening = [
        'a' => ['href' => true, 'ping' => true, 'xlink:href' => true],
        'animate' => ['attributename' => true, 'to' => true],
        'iframe' => ['src' => true, 'srcdoc' => true],
        'img' => ['alt' => true, 'src' => true, 'srcset' => true],
        'span' => ['data-x' => true, 'onclick' => true],
        'svg' => ['xmlns' => true],
    ];
    $filter = fn (array $allowedHtml) => array_merge($allowedHtml, $widening);
    $value = '<svg><a xlink:href="javascript:alert(1)">x</a><animate attributename="href" to="javascript:alert(1)"></animate></svg> '
        .'<a href="https://x.com" ping="https://x.com/p">l</a> <img alt="a" src="a.png" srcset="a.png 1x"> <iframe srcdoc="x"></iframe> '
        .'<span data-x="1" onclick="x()">s</span>';
    add_filter('site-reviews/sanitize/allowed-html', $filter);
    $sanitized = glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a');
    remove_filter('site-reviews/sanitize/allowed-html', $filter);

    // WordPress 7.2 removes an svg with its content and WordPress 7.1 keeps the link inside it
    expect($sanitized)->toEndWith('<a href="https://x.com">l</a> <img alt="a" src="a.png"/>  <span data-x="1">s</span>')
        ->and($sanitized)->not->toContain('<svg')
        ->and($sanitized)->not->toContain('<animate')
        ->and($sanitized)->not->toContain('javascript')
        ->and($sanitized)->not->toContain('xlink');
});

test('a meta tag, an event attribute and a raw-text element are never kept, even when the post list of WordPress is widened', function () {
    $widening = ['em' => ['onclick' => true], 'iframe' => ['src' => true], 'meta' => ['content' => true], 'script' => [], 'style' => []];
    $filter = fn (array $allowedHtml) => array_merge($allowedHtml, $widening);
    $postFilter = fn ($allowed, $context) => 'post' === $context ? array_merge($allowed, $widening) : $allowed;
    add_filter('site-reviews/sanitize/allowed-html', $filter);
    add_filter('wp_kses_allowed_html', $postFilter, 10, 2);
    $sanitized = glsr(Sanitizer::class)->sanitizeTextHtml('<iframe src="https://x.com"></iframe><meta content="x"><script>a</script><style>b</style><em onclick="x()">e</em>', 'a');
    remove_filter('wp_kses_allowed_html', $postFilter, 10);
    remove_filter('site-reviews/sanitize/allowed-html', $filter);

    expect($sanitized)->toBe('<em>e</em>');
});

/**
 * The attributes of $html that hold a scheme a browser would run or follow outside the allowed
 * protocols, as "tag[name=value]"; a text attribute is not looked at.
 *
 * @param string[] $textAttributes
 */
function attributesWithSchemes(string $html, array $textAttributes): array
{
    $found = [];
    $tags = new WP_HTML_Tag_Processor($html);
    while ($tags->next_tag()) {
        $tag = strtolower((string) $tags->get_tag());
        foreach ($tags->get_attribute_names_with_prefix('') ?? [] as $name) {
            $value = $tags->get_attribute($name);
            if (!is_string($value) || in_array($name, $textAttributes, true) || str_starts_with($name, 'aria-') || str_starts_with($name, 'data-')) {
                continue;
            }
            $bare = strtolower((string) preg_replace('/[\x00-\x20]/', '', $value));
            if (preg_match('/(?:javascript|vbscript):|(?:^|[^a-z0-9+.\-])(?:data|livescript):/', $bare)) {
                $found[] = "{$tag}[{$name}={$value}]";
                continue;
            }
            if (in_array($name, ['dynsrc', 'href', 'imagesrcset', 'lowsrc', 'ping', 'src', 'srcset', 'xlink:href', 'xml:base'], true)) {
                foreach (preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $item) {
                    if (strtolower(wp_kses_bad_protocol($item, wp_allowed_protocols())) !== strtolower($item)) {
                        $found[] = "{$tag}[{$name}={$value}]";
                    }
                }
            }
        }
    }
    return $found;
}

/**
 * A scheme word spelt as a browser still reads it: letters as references, nulls, tabs and a percent-encoded colon.
 */
function obfuscatedScheme(string $word): string
{
    $out = '';
    foreach (str_split($word) as $letter) {
        switch (mt_rand(0, 5)) {
            case 0:
                $out .= '&#'.ord($letter).';';
                break;
            case 1:
                $out .= sprintf('&#x%X;', ord($letter));
                break;
            case 2:
                $out .= '&amp;#'.ord($letter).';';
                break;
            case 3:
                $out .= $letter."\x00";
                break;
            default:
                $out .= $letter;
        }
    }
    $colon = [':', '&#58;', '&#x3a;', '&colon;', '%3a'][mt_rand(0, 4)];
    return ["\t", "\n", ' ', '&#xA0;', ''][mt_rand(0, 4)].$out.$colon;
}

test('no attribute a browser may follow keeps a script scheme, under every filter that widens the tags', function () {
    $filters = [
        'svg' => ['svg' => ['xmlns' => true], 'a' => ['href' => true, 'xlink:href' => true], 'animate' => ['attributename' => true, 'values' => true, 'to' => true, 'from' => true, 'by' => true], 'set' => ['attributename' => true, 'to' => true], 'text' => ['x' => true, 'y' => true], 'image' => ['href' => true, 'xlink:href' => true], 'use' => ['href' => true, 'xlink:href' => true]],
        'img' => ['img' => ['src' => true, 'srcset' => true, 'lowsrc' => true, 'dynsrc' => true, 'alt' => true, 'longdesc' => true]],
        'adownload' => ['a' => ['href' => true, 'download' => true, 'ping' => true]],
        'misc' => ['object' => ['data' => true, 'codebase' => true], 'form' => ['action' => true], 'button' => ['formaction' => true, 'name' => true], 'base' => ['href' => true], 'meta' => ['http-equiv' => true, 'name' => true, 'itemprop' => true, 'content' => true], 'input' => ['value' => true, 'placeholder' => true, 'formaction' => true], 'param' => ['name' => true, 'value' => true], 'iframe' => ['src' => true, 'srcdoc' => true], 'link' => ['href' => true, 'imagesrcset' => true], 'video' => ['poster' => true, 'src' => true], 'q' => ['cite' => true], 'td' => ['abbr' => true], 'optgroup' => ['label' => true], 'table' => ['summary' => true]],
    ];
    $schemes = ['javascript', 'vbscript', 'data', 'livescript', 'JaVaScRiPt'];
    $shapes = [
        '<object data="%s%s"></object>',
        '<form action="%s%s"><button>x</button></form>',
        '<svg><a><animate attributename="href" values="%s%s"></animate><text x="1" y="9">x</text></a></svg>',
        '<svg><a href="%s%s"><text x="1" y="9">x</text></a></svg>',
        '<img srcset="%s%s">',
        '<base href="%s%s">',
        '<a ping="%s%s">x</a>',
        '<a href="%s%s">x</a>',
        '<button formaction="%s%s">x</button>',
        '<svg><set attributename="xlink:href" to="%s%s"></set></svg>',
        '<link imagesrcset="%s%s">',
        '<video poster="%s%s"></video>',
        '<iframe srcdoc="%s%s"></iframe>',
        '<img longdesc="%s%s" src="x.png">',
        '<img src="%s%s">',
        '<input value="%s%s">',
        '<object data="%s%s" type="application/pdf"></object>',
        '<video src="%s%s"></video>',
        '<img alt="%s%s" src="x.png">',
        '<a download="%s%s" href="https://x.test/">x</a>',
        '<q cite="%s%s">x</q>',
        '<meta http-equiv="refresh" content="0;url=%s%s">',
        '<svg><image xlink:href="%s%s"></image></svg>',
        '<svg><use href="%s%s"></use></svg>',
    ];
    $payloads = ['alert(1)', 'msgbox(1)', 'text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg=='];
    $textAttributes = ['abbr', 'alt', 'label', 'placeholder', 'summary', 'value', 'title', 'class', 'id', 'name', 'content', 'download'];
    mt_srand(2026);
    $count = 0;
    $kept = []; // the values that keep the attribute the scheme is in, by tag and attribute
    foreach ($filters as $label => $widening) {
        $filter = fn (array $allowedHtml) => array_merge($allowedHtml, $widening);
        add_filter('site-reviews/sanitize/allowed-html', $filter);
        for ($i = 0; $i < 400; ++$i) {
            $scheme = obfuscatedScheme($schemes[mt_rand(0, count($schemes) - 1)]);
            $typed = sprintf($shapes[mt_rand(0, count($shapes) - 1)], $scheme, $payloads[mt_rand(0, count($payloads) - 1)]);
            $value = glsr(Sanitizer::class)->sanitizeTextHtml($typed, 'a');
            $page = Text::paragraphs($value, ['a']);
            foreach ([$value, $page, encodedTimes($value, 1), glsr(Sanitizer::class)->sanitizeTextHtml(encodedTimes($typed, 2), 'a')] as $html) {
                expect(attributesWithSchemes($html, $textAttributes))->toBe([], "{$label}: typed [{$typed}] became [{$value}]");
                expect($html)->not->toContain('<meta');
            }
            $written = new WP_HTML_Tag_Processor($value);
            while ($written->next_tag()) {
                foreach ($written->get_attribute_names_with_prefix('') ?? [] as $name) {
                    $pair = strtolower((string) $written->get_tag()).' '.$name;
                    $kept[$pair] = ($kept[$pair] ?? 0) + 1;
                }
            }
            $again = str_replace(' />', '/>', glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a')); // kses adds the space force_balance_tags() leaves out
            expect($again)->toBe(str_replace(' />', '/>', $value), "{$label}: a second pass changed [{$typed}]");
            ++$count;
        }
        remove_filter('site-reviews/sanitize/allowed-html', $filter);
    }
    expect($count)->toBe(1600)
        ->and(array_keys($kept))->toContain('a href', 'img longdesc', 'img src', 'object data', 'q cite', 'video poster', 'video src'); // the attributes that reach kses's scheme check
});

test('a text attribute keeps a scheme word as prose, and an address loses its scheme', function (string $typed, string $written) {
    $widening = ['a' => ['download' => true, 'href' => true], 'img' => ['alt' => true, 'src' => true], 'q' => ['cite' => true], 'table' => ['summary' => true], 'td' => ['abbr' => true], 'video' => ['poster' => true]];
    $filter = fn (array $allowedHtml) => array_merge($allowedHtml, $widening);
    add_filter('site-reviews/sanitize/allowed-html', $filter);
    $sanitized = glsr(Sanitizer::class)->sanitizeTextHtml($typed);
    remove_filter('site-reviews/sanitize/allowed-html', $filter);

    expect($sanitized)->toBe($written);
})->with([
    'td abbr' => ['<td abbr="javascript: the good parts">x</td>', '<td abbr="javascript: the good parts">x</td>'],
    'img alt' => ['<img alt="Data: 5 items; vbscript:none" src="x.png">', '<img alt="Data: 5 items; vbscript:none" src="x.png"/>'],
    'table summary' => ['<table summary="javascript:alert(1)"></table>', '<table summary="javascript:alert(1)"></table>'],
    'a download' => ['<a download="javascript:alert(1)" href="https://x.test/">x</a>', '<a download="javascript:alert(1)" href="https://x.test/">x</a>'],
    'q cite' => ['<q cite="javascript:alert(1)">x</q>', '<q cite="alert(1)">x</q>'],
    'video poster' => ['<video poster="javascript:alert(1)"></video>', '<video poster="alert(1)"></video>'],
]);

test('the allowed-html filter may return the shapes wp_kses() accepts', function () {
    $filter = fn () => ['' => [], 'a' => true, 'EM' => ['Title' => true], 'strong' => 'class', 7 => 'b'];
    add_filter('site-reviews/sanitize/allowed-html', $filter);
    $sanitized = glsr(Sanitizer::class)->sanitizeTextHtml('<a href="https://x.com">l</a> <em title="t" class="c">e</em> <strong class="c">s</strong> <b>b</b>', 'a');
    remove_filter('site-reviews/sanitize/allowed-html', $filter);

    expect($sanitized)->toBe('<a>l</a> <em title="t">e</em> <strong>s</strong> b');
});

test('a space around a tag name in a sanitizer key is ignored', function () {
    expect((new Sanitizer(['v' => '<a href="https://x.com">l</a> <br>'], ['v' => 'text-html:a , br']))->run()['v'])->toBe('<a href="https://x.com">l</a> <br />');
});

test('no megabyte of anything takes long to sanitize with the regex JIT off', function (string $unit) {
    $jit = ini_get('pcre.jit');
    ini_set('pcre.jit', '0');
    $value = str_repeat($unit, intdiv(1048576, strlen($unit)));
    $started = microtime(true);
    glsr(Sanitizer::class)->sanitizeText($value);
    glsr(Sanitizer::class)->sanitizeTextPlain($value.'>');
    glsr(Sanitizer::class)->sanitizeTextHtml($value.';', 'a');
    $elapsed = microtime(true) - $started;
    ini_set('pcre.jit', (string) $jit);
    expect($elapsed)->toBeLessThan(10.0);
})->with(['&', '<', '<&', '&lt;', '&#', '<a "', 'a<b ', '<em>x</em> ']);

test('no megabyte of anything takes long to sanitize', function (string $unit) {
    $value = str_repeat($unit, intdiv(1048576, strlen($unit)));
    $started = microtime(true);
    glsr(Sanitizer::class)->sanitizeTextPlain($value);
    glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a');
    expect(microtime(true) - $started)->toBeLessThan(5.0); // each takes well under a second; the margin is for a busy machine
})->with(['&', 'AT&T ', '<', '</', '<3 ', '<!--', '&lt;', 'a<b ', '<<em>', '<a "', '<a x', '&&#35;35;', '<em>x</em> ']);

test('a user name drops the domain of an email address, whatever comes before the @', function () {
    expect(glsr(Sanitizer::class)->sanitizeUserName('0@example.com'))->toBe('0')
        ->and(glsr(Sanitizer::class)->sanitizeUserName('jane@example.com'))->toBe('jane')
        ->and(glsr(Sanitizer::class)->sanitizeUserName('@handle'))->toBe('handle') // not an email address
        ->and(glsr(Sanitizer::class)->sanitizeUserName('Jane Doe <jane.doe@example.com>'))->toBe('Jane Doe');
});

/*
 * A reviewer's name follows WordPress for markup (& < > kept and encoded, as a display name is
 * stored) and our own rules for what a reader gives a meaning: a quote, an equals sign, a backtick,
 * a backslash, brackets and braces go, and so do control and format characters.
 */
test('a user name keeps the characters WordPress keeps, encoded, and loses the ones a reader gives a meaning', function () {
    $sanitize = fn (string $value) => glsr(Sanitizer::class)->sanitizeUserName($value);

    expect($sanitize('Tom & Jerry <3'))->toBe('Tom &amp; Jerry 3')
        ->and($sanitize('Tom &amp; Jerry'))->toBe('Tom &amp; Jerry')
        ->and($sanitize("O'Brien \u{2018}Bob\u{2019} \u{201C}The Man\u{201D}"))->toBe("O'Brien \u{2018}Bob\u{2019} \u{201C}The Man\u{201D}")
        ->and($sanitize('Jo"Ann x=1 `cmd` C:\\path [tag] {{ title }}'))->toBe('Jo Ann x 1 cmd C: path tag title')
        ->and($sanitize('Caf%C3%A9 Jos%E9'))->toBe('Caf Jos')
        ->and($sanitize("Zero\u{200B}Width \u{AD}soft \u{200E}marks\u{FEFF}"))->toBe("Zero\u{200B}Width \u{AD}soft \u{200E}marks\u{FEFF}") // an invisible character is kept
        ->and($sanitize("\u{A0} \u{3000}Kim\u{2003} "))->toBe('Kim')
        ->and($sanitize("\u{3164}Kim\u{3164}"))->toBe("\u{3164}Kim\u{3164}") // a filler is a letter to PHP; the name prints as it is
        ->and($sanitize("Flag \u{1F3F4}\u{E0067}\u{E0062}\u{E0073}\u{E0063}\u{E0074}\u{E007F} and \u{200D}join"))->toBe("Flag \u{1F3F4}\u{E0067}\u{E0062}\u{E0073}\u{E0063}\u{E0074}\u{E007F} and \u{200D}join")
        ->and($sanitize('&ltimg src=x onerror=alert(1)&gt'))->toBe('&amp;ltimg src x onerror alert(1)&amp;gt') // a reference with no semicolon is text
        ->and($sanitize('Price &lt 5 &ampcopy'))->toBe('Price &amp;lt 5 &amp;ampcopy')
        ->and($sanitize('<b>Bold</b> name'))->toBe('Bold name')
        ->and($sanitize('a &amp;lt;3 b'))->toBe('a &amp;lt;3 b') // encoded twice: read once, as a title is
        ->and($sanitize('a &amp;lt; b'))->toBe('a &amp;lt; b');

    mt_srand(12);
    $parts = ['Jo', 'Ann', ' ', '&', '<', '>', '"', '=', '`', '\\', '[', ']', '{', '}', '@', '&amp;', '&lt;', '&#60;', "\u{200B}", "\u{3164}", "\u{E9}", "\u{65E5}", '%3C', "'", "\u{2019}", '-', '.', '<b>', '</b>', 'script', "\u{1F600}"];
    for ($i = 0; $i < 500; ++$i) {
        $value = '';
        for ($j = mt_rand(1, 8); $j > 0; --$j) {
            $value .= $parts[mt_rand(0, count($parts) - 1)];
        }
        $name = $sanitize($value);
        $decoded = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        expect($decoded)->not->toMatch('/["`=\\\\\[\]{}@]|%[a-fA-F0-9]{2}/', json_encode($value))
            ->and($name)->not->toMatch('/[^&]<|^<|[\x00-\x1F\x7F]/', json_encode($value)) // every < is written as &lt;
            ->and($sanitize($name))->toBe($name, json_encode($value))
            ->and($name)->not->toMatch('/^[\s\p{Z}]|[\s\p{Z}]$/u', json_encode($value));
    }
});
