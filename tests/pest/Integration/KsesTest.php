<?php

use GeminiLabs\SiteReviews\Modules\Html\Kses;

uses()->group('plugin');

/*
 * Kses::filter() gives the same HTML on WordPress 7.1 and WordPress 7.2.
 */

test('a tag, a comment or a raw text element that never ends goes with the text after it', function (string $html, string $filtered) {
    expect(glsr(Kses::class)->filter($html, ['a' => ['href' => true], 'em' => []]))->toBe($filtered);
})->with([
    'a tag name' => ['apples<oranges', 'apples'],
    'a tag with text after it' => ['apples <oranges and pears', 'apples '],
    'an allowed tag' => ['Prices <em than the other shop', 'Prices '],
    'a link' => ['hello <a href="x', 'hello '],
    'a comment' => ['hello <!-- open', 'hello '],
    'a script' => ['before <script> after', 'before '],
]);

test('a bracket that starts no tag is text', function (string $html, string $filtered) {
    expect(glsr(Kses::class)->filter($html, ['em' => []]))->toBe($filtered);
})->with([
    'a comparison' => ['apples < oranges', 'apples &lt; oranges'],
    'a heart' => ['I <3 it, 5 <= 6', 'I &lt;3 it, 5 &lt;= 6'],
    'two brackets' => ['5 < 6 and 7 > 3', '5 &lt; 6 and 7 &gt; 3'],
]);

test('a raw text element that is not allowed goes with its content', function (string $name) {
    $kses = glsr(Kses::class);

    expect($kses->filter("<{$name}>alert(1)</{$name}>visible", ['em' => []]))->toBe('visible')
        ->and($kses->filter("<{$name}><em>x</em></{$name}> <em>after</em>", ['em' => []]))->toBe(' <em>after</em>');
})->with(Kses::RAW_TEXT_TAGS);

test('a raw text element that is allowed keeps its content', function () {
    expect(glsr(Kses::class)->filter('<textarea>x</textarea> <script>y</script>', wp_kses_allowed_html('post')))->toBe('<textarea>x</textarea> ');
});

test('an ampersand that starts no character reference with a semicolon is text', function (string $html, string $filtered) {
    expect(glsr(Kses::class)->filter($html, []))->toBe($filtered);
})->with([
    'a query string' => ['?a=1&region=us&copy=2', '?a=1&amp;region=us&amp;copy=2'],
    'a name with no semicolon' => ['&copy 2020', '&amp;copy 2020'],
    'a tag typed with no semicolons' => ['&ltimg src=x&gt', '&amp;ltimg src=x&amp;gt'],
    'two names' => ['Tom & Jerry', 'Tom &amp; Jerry'],
]);

test('a bracket inside an attribute value stays inside it', function (string $html, string $filtered) {
    expect(glsr(Kses::class)->filter($html, ['a' => ['href' => true, 'title' => true]]))->toBe($filtered);
})->with([
    'a closing bracket' => ['<a href="x" title="a > b">link</a>', '<a href="x" title="a &gt; b">link</a>'],
    'an opening bracket' => ['<a href="x" title="a < b">link</a>', '<a href="x" title="a &lt; b">link</a>'],
    'a tag' => ['<a href="x" title="<script>">one</a> two', '<a href="x" title="&lt;script&gt;">one</a> two'],
]);

test('an attribute with a name that is not allowed is removed', function () {
    expect(glsr(Kses::class)->filter('<a href="x" on"click="y">l</a>', ['a' => ['href' => true]]))->toBe('<a href="x">l</a>');
});

test('the less-than filter of WordPress is left as it was', function () {
    $priority = has_filter('pre_kses', 'wp_pre_kses_less_than');

    glsr(Kses::class)->filter('apples <oranges', []);
    expect(has_filter('pre_kses', 'wp_pre_kses_less_than'))->toBe($priority);

    remove_filter('pre_kses', 'wp_pre_kses_less_than');
    glsr(Kses::class)->filter('apples <oranges', []);
    $restored = has_filter('pre_kses', 'wp_pre_kses_less_than');
    add_filter('pre_kses', 'wp_pre_kses_less_than');
    expect($restored)->toBeFalse(); // a site that removed the filter keeps it removed
});
