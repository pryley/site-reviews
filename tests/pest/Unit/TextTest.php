<?php

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Modules\Console;

uses()->group('plugin');

test('decode reads each character reference once', function () {
    expect(Text::decode('caf&eacute; &#8217; &#x1F600; &lt;b&gt; &amp; &quot;q&quot;'))->toBe("caf\u{E9} \u{2019} \u{1F600} <b> & \"q\"")
        ->and(Text::decode('&amp;lt;b&amp;gt;'))->toBe('&lt;b&gt;') // one layer
        ->and(Text::decode('?a=1&region=us&param=2&copy 2020'))->toBe('?a=1&region=us&param=2&copy 2020') // no semicolon, no reference
        ->and(Text::decode("a\x02b\tc"))->toBe("ab\tc")
        ->and(Text::decode(null))->toBe('');
});

test('decode reads the Windows codes of an old export', function () {
    expect(Text::decode('It&#146;s great &#150; costs &#128;5'))->toBe("It\u{2019}s great \u{2013} costs \u{20AC}5");
});

test('escapeShortcodes encodes square brackets', function () {
    expect(Text::escapeShortcodes('<h4>[probe x=1]</h4>'))->toBe('<h4>&#091;probe x=1&#093;</h4>');
    expect(Text::escapeShortcodes('<a href="/?a=[b]" data-c=\'[1,2]\'>d</a>'))->toBe('<a href="/?a=&#091;b&#093;" data-c=\'&#091;1,2&#093;\'>d</a>');
});

test('escapeShortcodes encodes the entities do_shortcode decodes', function () {
    expect(Text::escapeShortcodes('&#91;probe&#93;'))->toBe('&#091;probe&#093;');
    expect(Text::escapeShortcodes('&#091;probe&#093;'))->toBe('&#091;probe&#093;');
    expect(Text::escapeShortcodes('&amp;#91;probe'))->toBe('&amp;#91;probe');
});

test('escapeShortcodes leaves script and style elements alone', function () {
    $html = '<script>var a = [1];</script><STYLE>a[b]{}</STYLE>';
    expect(Text::escapeShortcodes($html.'[c]'))->toBe($html.'&#091;c&#093;');
    expect(Text::escapeShortcodes('<script type="module">[1]</script>[c]'))->toBe('<script type="module">[1]</script>&#091;c&#093;');
});

test('escapeShortcodes encodes everything outside a complete script element', function () {
    expect(Text::escapeShortcodes('<script>[1]'))->toBe('<script>&#091;1&#093;');
    expect(Text::escapeShortcodes('< script>[1]</script>'))->toBe('< script>&#091;1&#093;</script>');
    expect(Text::escapeShortcodes('<scripted>[1]</scripted>'))->toBe('<scripted>&#091;1&#093;</scripted>');
});

test('escapeShortcodes encodes braces', function () {
    // Bricks reads a brace pair in rendered output as a dynamic data tag of its own.
    expect(Text::escapeShortcodes('<p>{probe} and {probe:x}</p>'))->toBe('<p>&#123;probe&#125; and &#123;probe:x&#125;</p>');
    expect(Text::escapeShortcodes('<div data-c=\'{"a":1}\'>d</div>'))->toBe('<div data-c=\'&#123;"a":1&#125;\'>d</div>');
    $once = Text::escapeShortcodes('<a title="{b}">{c} &#123;d&#125;</a>');
    expect($once)->toBe('<a title="&#123;b&#125;">&#123;c&#125; &#123;d&#125;</a>')
        ->and(Text::escapeShortcodes($once))->toBe($once);
});

test('escapeShortcodes leaves the braces of script and style elements alone', function () {
    $html = '<script>var a = {b: 1};</script><style>a{color:red}</style>';
    expect(Text::escapeShortcodes($html.'{c}'))->toBe($html.'&#123;c&#125;');
});

test('escapeShortcodes is idempotent', function () {
    $once = Text::escapeShortcodes('<a href="[b]">[c] &#91;d&#93;</a><script>[1]</script>');
    expect(Text::escapeShortcodes($once))->toBe($once);
});

test('escapeShortcodes encodes everything when the pattern fails', function () {
    $limit = ini_get('pcre.backtrack_limit');
    $jit = ini_get('pcre.jit');
    ini_set('pcre.jit', '0');
    ini_set('pcre.backtrack_limit', '1000'); // low enough for this script but not for the query the log runs
    $script = str_repeat('x', 5000);
    $result = Text::escapeShortcodes("<script>{$script}[1];</script>[c]");
    ini_set('pcre.backtrack_limit', $limit);
    ini_set('pcre.jit', $jit);
    expect($result)->toBe("<script>{$script}&#091;1&#093;;</script>&#091;c&#093;")
        ->and(glsr(Console::class)->get())->toContain('Text::escapeShortcodes');
});

test('initials', function () {
    expect(Text::initials((string) null, ' '))->toEqual('');
    expect(Text::initials('Steve', ' '))->toEqual('S');
    expect(Text::initials('Steve', '.'))->toEqual('S.');
    expect(Text::initials('Steve', '. '))->toEqual('S.');
    expect(Text::initials('Steve Jobs', ' '))->toEqual('S J');
    expect(Text::initials('Steve Jobs', '.'))->toEqual('S.J.');
    expect(Text::initials('Steve Jobs', '. '))->toEqual('S. J.');
    expect(Text::initials('Steve Paul Jobs', ' '))->toEqual('S P J');
    expect(Text::initials('Steve Paul Jobs', '.'))->toEqual('S.P.J.');
    expect(Text::initials('Steve Paul Jobs', '. '))->toEqual('S. P. J.');
});

test('name', function () {
    expect(Text::name('Steve'))->toEqual('Steve');
    expect(Text::name('Steve Jobs'))->toEqual('Steve Jobs');
    expect(Text::name('Steve Paul Jobs'))->toEqual('Steve Paul Jobs');
});

test('name first', function () {
    expect(Text::name('Steve', 'first'))->toEqual('Steve');
    expect(Text::name('Steve Jobs', 'first'))->toEqual('Steve');
    expect(Text::name('Steve Paul Jobs', 'first'))->toEqual('Steve');
});

test('name first initial', function () {
    expect(Text::name('Steve', 'first_initial'))->toEqual('S');
    expect(Text::name('Steve Jobs', 'first_initial'))->toEqual('S Jobs');
    expect(Text::name('Steve Paul Jobs', 'first_initial'))->toEqual('S Jobs');
});

test('name first initial period', function () {
    expect(Text::name('Steve', 'first_initial', 'period'))->toEqual('S.');
    expect(Text::name('Steve Jobs', 'first_initial', 'period'))->toEqual('S.Jobs');
    expect(Text::name('Steve Paul Jobs', 'first_initial', 'period'))->toEqual('S.Jobs');
});

test('name first initial period space', function () {
    expect(Text::name('Steve', 'first_initial', 'period_space'))->toEqual('S.');
    expect(Text::name('Steve Jobs', 'first_initial', 'period_space'))->toEqual('S. Jobs');
    expect(Text::name('Steve Paul Jobs', 'first_initial', 'period_space'))->toEqual('S. Jobs');
});

test('name last initial', function () {
    expect(Text::name('Steve', 'last_initial'))->toEqual('Steve');
    expect(Text::name('Steve Jobs', 'last_initial'))->toEqual('Steve J');
    expect(Text::name('Steve Paul Jobs', 'last_initial'))->toEqual('Steve J');
});

test('name last initial period', function () {
    expect(Text::name('Steve', 'last_initial', 'period'))->toEqual('Steve');
    expect(Text::name('Steve Jobs', 'last_initial', 'period'))->toEqual('Steve J.');
    expect(Text::name('Steve Paul Jobs', 'last_initial', 'period'))->toEqual('Steve J.');
});

test('name last initial period space', function () {
    expect(Text::name('Steve', 'last_initial', 'period_space'))->toEqual('Steve');
    expect(Text::name('Steve Jobs', 'last_initial', 'period_space'))->toEqual('Steve J.');
    expect(Text::name('Steve Paul Jobs', 'last_initial', 'period_space'))->toEqual('Steve J.');
});

test('name initials', function () {
    expect(Text::name('Steve', 'initials'))->toEqual('S');
    expect(Text::name('Steve Jobs', 'initials'))->toEqual('S J');
    expect(Text::name('Steve Paul Jobs', 'initials'))->toEqual('S P J');
});

test('name initials period', function () {
    expect(Text::name('Steve', 'initials', 'period'))->toEqual('S.');
    expect(Text::name('Steve Jobs', 'initials', 'period'))->toEqual('S.J.');
    expect(Text::name('Steve Paul Jobs', 'initials', 'period'))->toEqual('S.P.J.');
});

test('text becomes paragraphs', function () {
    expect(Text::paragraphs("First line\nSecond line"))
        ->toContain('<p>First line</p>')
        ->toContain('<p>Second line</p>');
});

test('an excerpt within the limit is a plain paragraph', function () {
    expect(Text::excerpt('one two', 55))->toBe('<p>one two</p>');
});

test('an excerpt over the limit hides the rest behind a toggle', function () {
    expect(Text::excerpt('one two three four five six seven eight', 3))->toBe(
        '<p class="glsr-hidden-text" data-show-less="Show less" data-show-more="Show more" data-trigger="expand">'
        .'one two three<span class="glsr-hidden"> four five six seven eight</span></p>'
    );
});

test('a paragraph past the cut is hidden whole', function () {
    $excerpt = Text::excerpt("short one\n\nsecond paragraph here", 2);

    expect($excerpt)->toContain('short one<span class="glsr-hidden"></span>')
        ->toContain('<p class="glsr-hidden">second paragraph here</p>');
});

test('texturized punctuation counts as one character, not as its entity', function () {
    // normalize() leaves a curly quote as the seven-character &#8220;. Counted as written, a
    // quoted review was cut six characters short per quote.
    $excerpt = Text::excerpt('He said "hello" and then left', 10, false);

    expect($excerpt)->toContain('He said &#8220;h<span class="glsr-hidden">ello&#8221; and then left</span>');
});

test('an entity does not count as a word, and a closing quote stays with its word', function () {
    $excerpt = Text::excerpt('I said "hello" to them all', 3);

    expect($excerpt)->toContain('I said &#8220;hello&#8221;<span class="glsr-hidden"> to them all</span>');
});

test('the words inside a tag count, and the tag survives the excerpt', function () {
    $excerpt = Text::excerpt('Great <a href="https://x.com">product</a> here and more words', 4, true, ['a']);

    expect($excerpt)->toContain('Great <a href="https://x.com">product</a> here and<span class="glsr-hidden"> more words</span>');
});

test('a tag that is open at the cut is closed before it and opened again after it', function () {
    expect(Text::excerpt('One <em>two three four</em> five', 2, true, ['a']))->toBe(
        '<p class="glsr-hidden-text" data-show-less="Show less" data-show-more="Show more" data-trigger="expand">'
        .'One <em>two</em><span class="glsr-hidden"><em> three four</em> five</span></p>'
    );
});

test('a cut at the end of a tag leaves the tag whole', function () {
    $excerpt = Text::excerpt('A <a href="https://x.com" title="t"><strong>bold link</strong></a> end', 3, true, ['a']);

    expect($excerpt)->toContain('A <a href="https://x.com" title="t"><strong>bold link</strong></a><span class="glsr-hidden"> end</span>');
});

test('a tag that is open at a line break is closed there and opened again in the next paragraph', function () {
    expect(Text::excerpt("One <strong>two\n\nthree</strong> four", 55, true, ['a']))
        ->toBe("<p>One <strong>two</strong></p>\n<p><strong>three</strong> four</p>");
});

test('an em, mark or strong tag nested more than two deep is dropped and its text is kept', function () {
    expect(Text::excerpt('<em>one <strong>two <mark>three</mark> four</strong> five</em>', 55, true, ['a']))
        ->toBe('<p><em>one <strong>two three four</strong> five</em></p>')
        ->and(Text::excerpt('<em>one <strong>two <mark>three</mark> four</strong> five</em>', 3, true, ['a']))
        ->toContain('<em>one <strong>two three</strong></em><span class="glsr-hidden"><em><strong> four</strong> five</em></span>');
});

test('a response of tags that are never closed makes an excerpt near its own size', function () {
    $value = str_repeat("<em><mark><strong>a\n", 400); // 8,000 characters
    expect(strlen(Text::excerpt($value, 55, true, ['a'])))->toBeLessThan(10 * strlen($value));
});

test('a long paragraph written without spaces is cut', function () {
    $excerpt = Text::excerpt(str_repeat("\u{3042}", 9000), 55);
    expect($excerpt)->toContain('<span class="glsr-hidden">')
        ->and(mb_strlen((string) strstr($excerpt, '<span class="glsr-hidden">', true)))->toBeLessThan(600);
});

test('a typed shortcode beside a tag is shown as typed', function () {
    expect(Text::excerpt('<em>Thanks</em> [gallery] for the kind words', 2, true, ['a']))
        ->toContain('<em>Thanks</em> &#091;gallery&#093;<span class="glsr-hidden"> for the kind words</span>');
});

test('HTML that the HTML Processor does not support is shown as text', function () {
    $text = 'One <a href="https://x.test/">two <mark>three <a href="https://y.test/">four</a></mark></a> five six';
    expect(Text::excerpt($text, 55, true, ['a']))->toBe('<p>One two three four five six</p>')
        ->and(Text::excerpt($text, 2, true, ['a']))
        ->toContain('>One two<span class="glsr-hidden"> three four five six</span></p>');
});

test('a cut is never inside a character reference', function () {
    expect(Text::excerpt('Tr&#xE8;s bon s&#xE9;jour', 1))
        ->toContain('>Tr&#xE8;s<span class="glsr-hidden"> bon s&#xE9;jour</span>')
        ->and(Text::excerpt('Tr&#xE8;s bon s&#xE9;jour', 3, false))
        ->toContain('>Tr&#xE8;<span class="glsr-hidden">s bon s&#xE9;jour</span>');
});

test('a tag a snippet allows is kept whole with the bold text around it', function () {
    $allow = fn () => array_intersect_key(wp_kses_allowed_html('post'), array_flip(['img', 'strong']));
    add_filter('site-reviews/sanitize/allowed-html', $allow);
    try {
        $excerpt = Text::excerpt('The view from <strong>our room</strong> <img src="https://x.test/a.jpg" alt="view"> was worth every cent', 6, true, ['a']);
        expect($excerpt)->toContain('The view from <strong>our room</strong> <img')
            ->toContain(' was<span class="glsr-hidden"> worth every cent</span>')
            ->and(substr_count($excerpt, '<img'))->toBe(1);
    } finally {
        remove_filter('site-reviews/sanitize/allowed-html', $allow);
    }
});

test('a tag that is never closed, or closed without being opened, leaves no tag open', function () {
    $tags = fn (string $html) => [preg_match_all('/<(em|p|span)\b/', $html), preg_match_all('~</(em|p|span)>~', $html)];

    foreach (['<em>one two three four', "<em>one two\n\nthree four", 'one</em> two three four', "one</em> two\n\nthree four"] as $text) {
        [$opened, $closed] = $tags(Text::excerpt($text, 2, true, ['a']));
        expect($opened)->toBe($closed);
    }
    expect(Text::excerpt('<em>one two three four', 2, true, ['a']))->toContain('<em>one two</em><span class="glsr-hidden"><em> three four</em></span>');
});

test('an excerpt cut by characters counts the text of a tag, not the tag', function () {
    expect(Text::excerpt('One <em>two three</em> four', 6, false, ['a']))
        ->toContain('One <em>tw</em><span class="glsr-hidden"><em>o three</em> four</span>');
});

test('a character typed in the text is not read as a tag of the excerpt', function () {
    expect(Text::excerpt('Five ⍈ stars and <strong>bold</strong> words', 55, true, ['a']))
        ->toBe('<p>Five ⍈ stars and <strong>bold</strong> words</p>');
});

test('the text beside a tag keeps its entities', function () {
    expect(Text::excerpt('Tom & <em>Jerry</em> ate 3 < 4 pies', 55, true, ['a']))->toBe('<p>Tom &amp; <em>Jerry</em> ate 3 &lt; 4 pies</p>');
});

test('a web address is one word of an excerpt', function () {
    expect(Text::excerpt('Breakfast at https://example.org/menu/breakfast?day=1 was fresh and the room was spotless', 5))
        ->toContain('was fresh<span class="glsr-hidden"> and the room was spotless</span>');
});

test('a cut inside bold text closes the tag before the cut and opens it again after', function () {
    expect(Text::excerpt('Thank you for the <strong>kind words about our whole team</strong>, we read every one.', 5, true, ['a']))->toBe(
        '<p class="glsr-hidden-text" data-show-less="Show less" data-show-more="Show more" data-trigger="expand">'
        .'Thank you for the <strong>kind</strong><span class="glsr-hidden"><strong> words about our whole team</strong>, we read every one.</span></p>'
    );
});

test('a link is never cut: the excerpt shows all of it and cuts after it', function () {
    $excerpt = Text::excerpt('See <a href="https://x.com">our full reply here</a> for more details', 3, true, ['a']);

    expect($excerpt)->toContain('See <a href="https://x.com">our full reply here</a><span class="glsr-hidden"> for more details</span>')
        ->and(substr_count($excerpt, '<a '))->toBe(1);
    expect(Text::excerpt('See <a href="https://x.com">our full reply here</a>', 3, true, ['a']))
        ->toBe('<p>See <a href="https://x.com">our full reply here</a></p>'); // nothing is left to hide
    expect(Text::excerpt('One two <a href="https://x.com">three four</a> five', 2, true, ['a']))
        ->toContain('One two<span class="glsr-hidden"> <a href="https://x.com">three four</a> five</span>'); // the words of a link count
});

dataset('reviews without spaces', [ // the text, its first 10 words with the intl extension's dictionaries, and its first 10 characters
    'japanese' => ['スタッフの対応がとても丁寧で、部屋も清潔でした。朝食のビュッフェは種類が豊富で、特に焼きたてのパンが美味しかったです。', 'スタッフの対応がとても丁寧で、部屋も清潔', 'スタッフの対応がとて'],
    'chinese' => ['酒店位置很好，离地铁站只有五分钟的路程。房间干净整洁，服务人员非常热情周到。', '酒店位置很好，离地铁站只有五分钟的路程。', '酒店位置很好，离地铁站'],
    'thai' => ['ห้องพักสะอาดมากและพนักงานเป็นมิตร อาหารเช้าอร่อยและมีให้เลือกหลากหลาย', 'ห้องพักสะอาดมากและพนักงานเป็นมิตร อาหารเช้า', 'ห้องพักสะอาด'],
]);

test('a review written without spaces is cut by word where the intl extension knows its words', function (string $text, string $words) {
    expect(excerptParts(Text::excerpt($text, 10))[0])->toBe($words);
})->with('reviews without spaces')->skip(function () {
    $iterator = IntlBreakIterator::createWordInstance('');
    $iterator->setText('これは'); // two words to a dictionary, one without
    return 2 !== count(iterator_to_array($iterator->getPartsIterator()));
}, 'this PHP has no ICU word dictionaries');

test('a review written without spaces is cut by character without the intl extension', function (string $text, string $words, string $characters) {
    \GeminiLabs\SiteReviews\Tests\armFailingFunction('extension_loaded');
    try {
        expect(excerptParts(Text::excerpt($text, 10))[0])->toBe($characters);
    } finally {
        \GeminiLabs\SiteReviews\Tests\disarmFailingFunctions();
    }
})->with('reviews without spaces');

test('a review written without spaces is cut by character where the intl extension has no dictionaries', function (string $text, string $words, string $characters) {
    expect(excerptParts(Text::excerpt($text, 10))[0])->toBe($characters);
})->with('reviews without spaces')->skip(function () {
    $iterator = IntlBreakIterator::createWordInstance('');
    $iterator->setText('これは');
    return 2 === count(iterator_to_array($iterator->getPartsIterator()));
}, 'this PHP has ICU word dictionaries');

test('the punctuation around a word written without spaces stays with the word', function () {
    expect(Text::excerpt('很好。', 1))->toBe('<p>很好。</p>')
        ->and(excerptParts(Text::excerpt('「こんにちは」と言った', 1))[0])->toBe('「こんにちは」')
        ->and(excerptParts(Text::excerpt('(東京)は良い', 1))[0])->toBe('(東京)')
        ->and(excerptParts(Text::excerpt('パーティーは楽しかった', 1))[0])->toBe('パーティー'); // a long vowel mark is part of its word
})->skip(function () {
    $iterator = IntlBreakIterator::createWordInstance('');
    $iterator->setText('これは');
    return 2 !== count(iterator_to_array($iterator->getPartsIterator()));
}, 'this PHP has no ICU word dictionaries');

test('the punctuation around a character stays with the character without the intl extension', function () {
    \GeminiLabs\SiteReviews\Tests\armFailingFunction('extension_loaded');
    try {
        expect(excerptParts(Text::excerpt('(東京)は良い', 1))[0])->toBe('(東')
            ->and(excerptParts(Text::excerpt('(東京)は良い', 2))[0])->toBe('(東京)')
            ->and(Text::excerpt('很好。', 2))->toBe('<p>很好。</p>');
    } finally {
        \GeminiLabs\SiteReviews\Tests\disarmFailingFunctions();
    }
});

test('a tag that opens at the cut is hidden with its text', function () {
    expect(Text::excerpt('Great stay<strong> and friendly staff</strong> all week', 2, true, ['a']))
        ->toContain('Great stay<span class="glsr-hidden"><strong> and friendly staff</strong> all week</span>')
        ->and(Text::excerpt('One<em>two</em> three', 3, false, ['a']))->toContain('One<span class="glsr-hidden"><em>two</em> three</span>');
});

test('a review written with spaces is cut the same with and without the intl extension', function () {
    $text = 'We stayed four nights — nothing was too much trouble at all';
    $with = Text::excerpt($text, 6);
    \GeminiLabs\SiteReviews\Tests\armFailingFunction('extension_loaded');
    try {
        $without = Text::excerpt($text, 6);
    } finally {
        \GeminiLabs\SiteReviews\Tests\disarmFailingFunctions();
    }
    expect($without)->toBe($with)
        ->toContain('nights — nothing<span class="glsr-hidden"> was too much trouble at all</span>'); // a dash between spaces is a word
});

test('text typed with separate accents is counted as it is written', function () {
    $text = "Kha\u{301}ch sa\u{323}n ra\u{302}\u{301}t to\u{302}\u{301}t"; // four words

    expect(Text::excerpt($text, 55))->not->toContain('glsr-hidden');
    expect(preg_split('/ /', excerptParts(Text::excerpt($text, 2))[0]))->toHaveCount(2);
});

test('a length of 0 shows the whole text in words and in characters', function () {
    expect(Text::excerpt('one two three', 0))->toBe('<p>one two three</p>')
        ->and(Text::excerpt('one two three', 0, false))->toBe('<p>one two three</p>');
});

test('name initials period space', function () {
    expect(Text::name('Steve', 'initials', 'period_space'))->toEqual('S.');
    expect(Text::name('Steve Jobs', 'initials', 'period_space'))->toEqual('S. J.');
    expect(Text::name('Steve Paul Jobs', 'initials', 'period_space'))->toEqual('S. P. J.');
});

/*
 * The excerpt's unit is words unless the caller asks for characters, whatever the site's language.
 * The visible and the hidden text together are the whole text.
 */

/**
 * The text of the excerpt's HTML, visible and hidden, decoded as a reader sees it.
 *
 * @return array{0: string, 1: string}
 */
function excerptParts(string $html): array
{
    $visible = preg_replace('~<span class="glsr-hidden">.*?</span>|<p class="glsr-hidden">.*?</p>~s', '', $html);
    preg_match_all('~<span class="glsr-hidden">(.*?)</span>|<p class="glsr-hidden">(.*?)</p>~s', $html, $hidden);
    $hidden = implode("\n", array_map(fn ($a, $b) => $a.$b, $hidden[1], $hidden[2]));
    $all = str_replace('</p>', "\n", $html); // the hidden span continues its paragraph
    return [Text::decode(wp_strip_all_tags((string) $visible)), Text::decode(wp_strip_all_tags($hidden)), Text::decode(wp_strip_all_tags($all))];
}

/**
 * Run the test with the site counting words the way the type says, as wp_trim_words() reads it.
 */
function withWordCountType(string $type, callable $test): void
{
    $was = $GLOBALS['wp_locale']->word_count_type;
    $GLOBALS['wp_locale']->word_count_type = $type;
    try {
        $test();
    } finally {
        $GLOBALS['wp_locale']->word_count_type = $was;
    }
}

test('an excerpt shows exactly the limit of words or characters and hides the rest, whatever the text', function () {
    mt_srand(2026);
    $pieces = ['word', 'two', "\u{E9}t\u{E9}", "\u{1F600}", "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", 'a"b', "c'd", '<em>', '</em>', '<a href="https://x.test/?a=1&b=2">', '</a>', '&amp;', '&lt;', '3 < 4', 'e&#769;', "x\u{301}", '[tag]', '{{ t }}', ' ', ' ', '  ', "\n", "\n\n", '!', '...', ','];
    for ($i = 0; $i < 300; ++$i) {
        $text = '';
        for ($j = mt_rand(1, 20); $j > 0; --$j) {
            $text .= $pieces[mt_rand(0, count($pieces) - 1)];
        }
        $limit = mt_rand(1, 6);
        $whole = Text::decode(wp_strip_all_tags(preg_replace('/\s+/u', ' ', Text::normalize($text, ['a']))));
        foreach ([true, false] as $splitWords) {
            $html = Text::excerpt($text, $limit, $splitWords, ['a']);
            [$visible, $hidden, $all] = excerptParts($html);
            $label = json_encode([$text, $limit, $splitWords]);
            expect(trim((string) preg_replace('/\s+/u', ' ', $all)))->toBe(trim((string) preg_replace('/\s+/u', ' ', $whole)), $label); // nothing is lost
            expect(mb_check_encoding($visible, 'UTF-8'))->toBeTrue($label);
            expect(preg_match_all('/<(a|em)\b/', $html))->toBe(preg_match_all('~</(a|em)>~', $html), $label); // every tag that opens is closed
            if ('' === trim($hidden)) {
                continue; // the whole text fits
            }
            $shown = trim((string) preg_replace('/\s+/u', ' ', $visible));
            $counted = $splitWords
                ? count(preg_split('/ /', $shown, -1, PREG_SPLIT_NO_EMPTY))
                : mb_strlen(str_replace("\n", '', rtrim($visible, " \n"))); // a paragraph break is not a character
            if (str_contains($html, '<a ')) {
                expect($counted)->toBeGreaterThanOrEqual($splitWords ? $limit : 1, $label); // a link is never cut
            } elseif ($splitWords) {
                expect($counted)->toBe($limit, $label);
            } else {
                expect($counted)->toBeLessThanOrEqual($limit, $label);
            }
        }
        expect(excerptParts(Text::excerpt($text, 0, true, ['a']))[1])->toBe(''); // a limit of 0 hides nothing
    }
});

test('an excerpt is the same whatever the word count type of the site\'s language', function () {
    $excerpt = Text::excerpt('one two three four', 2);
    expect($excerpt)->toContain('one two<span class="glsr-hidden"> three four</span>');
    foreach (['characters_excluding_spaces', 'characters_including_spaces'] as $type) {
        withWordCountType($type, function () use ($excerpt) {
            expect(Text::excerpt('one two three four', 2))->toBe($excerpt);
        });
    }
    expect(Text::excerpt("ab\u{1F468}\u{200D}\u{1F469}cd ef", 4, false))->toContain("ab\u{1F468}\u{200D}<span class=\"glsr-hidden\">\u{1F469}cd ef</span>") // a joined emoji is its code points
        ->and(Text::excerpt('abcdef gh', 4, false))->toContain('abcd<span class="glsr-hidden">ef gh</span>');
});

test('no shortcode runs in rendered text, and a typed shortcode or smiley shows as typed', function () {
    add_shortcode('glsr_text_probe', fn () => 'RAN');
    $typed = 'See [glsr_text_probe] and [gallery] and :mrgreen: and {{ x }} and [glsr_text_probe a="b"]';
    try {
        foreach ([Text::normalize($typed), Text::paragraphs($typed), Text::excerpt($typed, 55), Text::excerpt($typed, 3), Text::excerpt($typed, 3, false), Text::paragraphs($typed, ['a']), Text::excerpt($typed, 2, true, ['a'])] as $rendered) {
            expect(do_shortcode($rendered))->toBe($rendered)
                ->and($rendered)->not->toContain('RAN')
                ->and($rendered)->not->toContain('<img')
                ->and(Text::decode($rendered))->toContain('[glsr_text_probe]')
                ->and(Text::decode($rendered))->toContain('[gallery]')
                ->and(Text::decode($rendered))->toContain(':mrgreen:')
                ->and(Text::decode($rendered))->toContain('{{ x }}');
        }
        expect(Text::decode(Text::normalize($typed)))->toContain('[glsr_text_probe a="b"]'); // a registered shortcode's quotes stay straight
    } finally {
        remove_shortcode('glsr_text_probe');
    }
});

test('the excerpt grows linearly with the value and holds a line with an open tag in little memory', function () {
    $shapes = [
        '<em>a'."\n",
        '<em>a<strong>b<mark>c'."\n",
        '<em>a</em>'."\n",
        'a'."\n",
        '<a href="https://x.test/">l</a> word '."\n",
        '<em>a',
        'word word word ',
    ];
    foreach ($shapes as $shape) {
        $sizes = [];
        $times = [];
        foreach ([1250, 2500, 5000, 10000] as $characters) { // a response holds 10,000 at most
            $value = str_repeat($shape, intdiv($characters, strlen($shape)));
            $best = INF;
            for ($run = 0; $run < 3; ++$run) {
                $start = hrtime(true);
                $excerpt = Text::excerpt($value, 55, true, ['a']);
                $best = min($best, hrtime(true) - $start);
            }
            $sizes[] = strlen($excerpt);
            $times[] = $best;
        }
        $ratios = [];
        for ($i = 1; $i < count($times); ++$i) {
            expect($sizes[$i] / $sizes[$i - 1])->toBeLessThan(2.5, json_encode($shape)); // twice the input, not four times
            $ratios[] = $times[$i] / max(1, $times[$i - 1]);
        }
        sort($ratios);
        expect($ratios[intdiv(count($ratios), 2)])->toBeLessThan(3, json_encode($shape)); // the nested shape measures 2.4
    }
    $peaks = [];
    foreach ([357, 714, 1428] as $lines) { // about 2,500, 5,000 and 10,000 characters
        $value = str_repeat("<em>a\n", $lines);
        Text::excerpt($value, 55, true, ['a']); // the first run of a size allocates what the next ones reuse
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $excerpt = Text::excerpt($value, 55, true, ['a']);
        $peaks[$lines] = memory_get_peak_usage() - $before;
        expect(strlen($excerpt))->toBeGreaterThan(0);
    }
    expect($peaks[714])->toBeLessThan(10 * 1024 * 1024, json_encode($peaks))
        ->and($peaks[1428] / max(1, $peaks[357]))->toBeLessThan(6, json_encode($peaks)); // four times the input, not sixteen
});

test('wptexturize() reads a value of the sanitizers\' ceiling quickly on its worst shapes', function () {
    $fill = fn (string $unit, int $n) => substr(str_repeat($unit, intdiv($n, strlen($unit)) + 1), 0, $n);
    $stretch = fn (int $n) => substr(str_repeat('1.', intdiv($n, 2) + 1), 0, $n - 1).'1'; // digits and points, a digit at each end
    $shapes = [
        'max-x-each' => fn ($n) => '1x1 '.$fill($stretch(10000).'x1 ', $n),
        'max-spaced' => fn ($n) => '1x1 '.$fill($stretch(10000).' ', $n),
        'max-xa' => fn ($n) => '1x1 '.$fill($stretch(10000).'xa ', $n),
        'max-xa-tagged' => fn ($n) => '1x1 '.$fill('<b>'.$stretch(10000).'xa</b> ', $n),
        'stretch1000' => fn ($n) => '1x1 '.$fill($stretch(1000).' '.$fill('the dogs ran far and it was fine ', 23), $n),
        'prose' => fn ($n) => '1x1 '.$fill('He said "don\'t" -- it\'s 9\' tall... (tm) and the dogs\' bowls - ok. ', $n),
        'dq-open' => fn ($n) => '1x1 '.$fill(' "a', $n),
        'digits (one run)' => fn ($n) => '1x1 '.$stretch($n),
        'digits-xa (one run)' => fn ($n) => '1x1 '.$stretch($n - 2).'xa',
        'digits-x1 (one run)' => fn ($n) => '1x1 '.$stretch($n - 2).'x1',
        '9x9 repeated' => fn ($n) => $fill('9x9 ', $n),
        'prose, 4-byte characters' => fn ($n) => '1x1 '.$fill("He said \"don't\" \u{1F600} -- it's 9' tall... ", $n),
    ];
    foreach ($shapes as $name => $make) {
        $value = $make(20000);
        $best = INF;
        for ($run = 0; $run < 3; ++$run) {
            $start = hrtime(true);
            wptexturize($value);
            $best = min($best, (hrtime(true) - $start) / 1e6);
        }
        expect($best)->toBeLessThan(100, "{$name}: {$best} ms"); // the ceiling of text-plain and text-html is 20,000 characters
    }
});

test('the Text helper holds public static functions only', function () {
    foreach (glob(dirname(__DIR__, 3).'/plugin/Helpers/*.php') ?: [] as $file) {
        $class = new ReflectionClass('GeminiLabs\\SiteReviews\\Helpers\\'.basename($file, '.php'));
        $methods = $class->getMethods(ReflectionMethod::IS_PROTECTED | ReflectionMethod::IS_PRIVATE);
        expect(array_map(fn ($method) => $method->name, $methods))->toBe([], $class->getName());
        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            expect($method->isStatic())->toBeTrue("{$class->getName()}::{$method->name}");
        }
    }
});
