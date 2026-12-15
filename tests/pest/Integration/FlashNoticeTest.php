<?php

use GeminiLabs\SiteReviews\Modules\Notice;

use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * Modules\Notice, the flash-message queue behind every admin action's feedback
 * (distinct from Notices\*, the persistent admin banners). The transient is how
 * a notice survives the redirect after a POST.
 */

beforeEach(function () {
    resetPluginState();
    glsr(Notice::class)->clear();
});

afterEach(function () {
    glsr(Notice::class)->clear();
    delete_transient(glsr()->prefix.'notices');
});

test('a stored notice survives into the next request, once', function () {
    glsr(Notice::class)->addSuccess('Settings saved.')->store();
    expect(get_transient(glsr()->prefix.'notices'))->not->toBeFalse();

    // "the next request": a fresh Notice picks the transient up and burns it
    $nextRequest = new Notice();
    expect($nextRequest->get())->toContain('Settings saved.')
        ->and(get_transient(glsr()->prefix.'notices'))->toBeFalse();

    // and the request after that starts clean
    expect((new Notice())->get())->toBe('');
});

/**
 * The tags, attributes and address schemes WordPress's Tag Processor reads in the notices' HTML.
 *
 * @return array{attributes: string[], schemes: string[], tags: string[]}
 */
function noticeMarkup(string $html): array
{
    $read = ['attributes' => [], 'schemes' => [], 'tags' => []];
    $p = new WP_HTML_Tag_Processor($html);
    while ($p->next_tag()) {
        $read['tags'][] = strtolower($p->get_tag());
        foreach ($p->get_attribute_names_with_prefix('') ?? [] as $name) {
            $read['attributes'][] = $name;
            $value = $p->get_attribute($name);
            if (in_array($name, wp_kses_uri_attributes(), true) && is_string($value) && preg_match('/^\s*([a-z][a-z0-9+.\-]*):/i', $value, $m)) {
                $read['schemes'][] = strtolower($m[1]);
            }
        }
    }
    return array_map(fn (array $items) => array_values(array_unique($items)), $read);
}

test('the plugin\'s own markup keeps its tags and attributes, and a detail or message keeps nothing outside them', function () {
    $own = [
        glsr_admin_link('settings.general', 'the General tab'),
        glsr_admin_link('tools.console', 'the Console', 'glsr-console-expand'),
        '<strong>Bold</strong> and <em>plain</em> with <code>code</code>, a <mark>mark</mark>,<br />a <span class="dashicons dashicons-yes"></span> and <a href="https://example.org/" rel="noopener" target="_blank">a link</a>.', // wpautop() writes the line break <br />, as today
    ];
    glsr(Notice::class)->addSuccess($own, ['<mark>Duplicate row</mark> and <code>x</code>']);
    $html = glsr(Notice::class)->get();
    $ampersand = fn (string $text) => str_replace(['&#038;', '&#38;'], '&amp;', $text); // WordPress 7.2 keeps the &#38; of a URL and WordPress 7.1 writes &amp;
    foreach ($own as $markup) {
        expect($ampersand($html))->toContain($ampersand($markup));
    }
    glsr(Notice::class)->clear();

    $hostile = [
        '<script>alert(1)</script>',
        '<img src=x onerror=alert(1)>',
        '<a href="javascript:alert(1)">x</a>',
        '<a href="jav&#x09;ascript:alert(1)">x</a>',
        '<a href="data:text/html,x">x</a>',
        '<a href="https://x.test/" onmouseover="alert(1)">x</a>',
        '<svg onload=alert(1)><circle r="1"/></svg>',
        '<iframe srcdoc="<script>alert(1)</script>"></iframe>',
        '<style>body{display:none}</style>',
        '<math><mi href="javascript:alert(1)">x</mi></math>',
        '</li></ul><script>alert(1)</script><ul><li>',
        '<!-- a comment --><b onclick="x">b</b>',
        '<!-<!---->-- wp:paragraph -->text',
        '<!-- unclosed <script>alert(1)</script>',
        '<span class="x" onfocus="alert(1)" tabindex="0">s</span>',
        '<code onmouseover="alert(1)">c</code>',
        '<button onclick="alert(1)">b</button>',
        '<a href="https://x.test/" data-expand="#x" data-other="y">a</a>',
    ];
    glsr(Notice::class)->addError($hostile, $hostile);
    $read = noticeMarkup(glsr(Notice::class)->get());
    expect(array_diff($read['tags'], ['a', 'br', 'button', 'code', 'div', 'em', 'li', 'mark', 'p', 'span', 'strong', 'ul']))->toBe([]) // the notice's own div, p, button, ul and li
        ->and(array_filter($read['attributes'], fn ($name) => str_starts_with($name, 'on') || in_array($name, ['srcdoc', 'style', 'tabindex'], true)))->toBe([])
        ->and(array_diff($read['schemes'], wp_allowed_protocols()))->toBe([])
        ->and(glsr(Notice::class)->get())->not->toContain('<script');
});

test('a link keeps its data attributes and another tag does not', function () {
    glsr(Notice::class)->addError('<a href="https://x.test/" data-expand="#x" data-other>a</a> <em data-x="1">b</em>');

    expect(glsr(Notice::class)->get())
        ->toContain('data-expand="#x"')
        ->toContain('data-other')
        ->toContain('<em>b</em>');
});

test('a WP_Error can be handed over directly as the message', function () {
    glsr(Notice::class)->addError(new WP_Error('code', 'The thing failed spectacularly.'));

    expect(glsr(Notice::class)->get())->toContain('The thing failed spectacularly.')
        ->and(glsr(Notice::class)->get())->toContain('notice-error');
});
