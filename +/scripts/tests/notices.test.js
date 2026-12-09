const assert = require('node:assert/strict');
const { test } = require('node:test');
const { loadAdmin, loadNotices } = require('./harness.js');

// What a screen without the admin bundle prints: a dismissible notice of ours, with WordPress's X.
const HTML = `
<hr class="wp-header-end">
<div class="notice notice-error is-dismissible glsr-notice bulk-action-notice" data-notice="gatekeeper">
    <p>Something is wrong. <button type="button" class="button-link bulk-action-errors-collapsed" aria-expanded="false">Show more details</button></p>
    <ul class="bulk-action-errors hidden"><li>Detail</li></ul>
    <button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss this notice.</span></button>
</div>
<div class="notice glsr-notice glsr-notice-popup" data-notice="write-review">
    <div class="glsr-notice-buttons"><button type="button" data-dismiss="interval">Remind me later</button></div>
</div>`;

const fakeFetch = (window) => {
    const calls = [];
    window.fetch = async (url, options = {}) => {
        calls.push({ options, url: String(url) })
        return { headers: { get: () => 'application/json' }, json: async () => ({}), ok: true, status: 200, text: async () => '{}' };
    };
    return calls;
};

test('the X of a notice sends its dismissal to plugin/notices/{key}', async () => {
    const { window } = loadNotices({ html: HTML });
    const calls = fakeFetch(window);
    window.document.querySelector('[data-notice="gatekeeper"] .notice-dismiss').click()
    await new Promise(resolve => setTimeout(resolve, 10));
    assert.equal(calls.length, 1)
    assert.ok(calls[0].url.endsWith('/site-reviews/v1/plugin/notices/gatekeeper'))
    assert.equal(calls[0].options.headers['X-HTTP-Method-Override'], 'DELETE')
});

test('a "remind me later" button snoozes the notice with a PUT', async () => {
    const { window } = loadNotices({ html: HTML });
    const calls = fakeFetch(window);
    window.document.querySelector('[data-notice="write-review"] [data-dismiss="interval"]').click()
    await new Promise(resolve => setTimeout(resolve, 10));
    assert.ok(calls[0].url.endsWith('/plugin/notices/write-review'))
    assert.equal(calls[0].options.headers['X-HTTP-Method-Override'], 'PUT')
    assert.equal(JSON.parse(calls[0].options.body).until, 'interval')
});

test('the details toggle of a bulk-action notice opens and closes the list', () => {
    const { window } = loadNotices({ html: HTML });
    const button = window.document.querySelector('.bulk-action-notice button.button-link');
    const errors = window.document.querySelector('.bulk-action-errors');
    button.click()
    assert.equal(errors.classList.contains('hidden'), false)
    assert.equal(button.getAttribute('aria-expanded'), 'true')
    button.click()
    assert.equal(errors.classList.contains('hidden'), true)
});

test('the banner moves into the page header and shows after a second', async () => {
    const { window } = loadNotices({ html: `<div id="glsr-page-header"></div><div class="glsr-notice glsr-notice-banner" data-notice="license-promoted" style="display: none;"></div>` });
    const banner = window.document.querySelector('#glsr-page-header > .glsr-notice-banner');
    assert.ok(banner)
    await new Promise(resolve => setTimeout(resolve, 1100));
    assert.equal(window.getComputedStyle(banner).display, 'block')
});

// A screen that prints no #glsr-notices, with WordPress's own message and a popup of ours.
const MESSAGE = `
<hr class="wp-header-end">
<div id="message" class="notice updated"><p>Category updated.</p></div>
<div class="glsr-notice glsr-notice-popup" data-notice="welcome"><div>Hello!</div></div>`;

test('a popup leaves the message of WordPress on the page', () => {
    const { document } = loadAdmin({ html: MESSAGE }).window;
    assert.ok(document.querySelector('#glsr-notices > .glsr-notice-popup'))
    assert.equal(document.querySelector('#message')?.textContent, 'Category updated.')
});

test('the notices of a request replace the message of WordPress on a screen that prints no #glsr-notices', () => {
    const { window } = loadAdmin({ html: MESSAGE });
    window.scrollTo = () => {};
    window.GLSR.Notice.render('<div class="notice notice-success"><p>Done.</p></div>')
    assert.equal(window.document.querySelector('#message'), null)
    assert.equal(window.document.querySelector('#glsr-notices').textContent, 'Done.')
});

test('a notice the script adds shows the text and the links of its message', () => {
    const { window } = loadAdmin({ html: MESSAGE });
    window.scrollTo = () => {};
    window.GLSR.Notice.add('warning', '<p>Tom &amp; <b>Jerry</b> <img src=x onerror="window.ran = 1"><script>window.ran = 1</script></p><p>See the <a href="/wp-admin/site-health.php?tab=debug" class="x" data-expand="#card" onclick="window.ran = 1" style="color:red" target="_blank">Site <i>Health</i> Info</a>.</p>')
    const notice = window.document.querySelector('#glsr-notices .notice.notice-warning.inline.is-dismissible');
    assert.ok(notice)
    assert.equal(window.ran, undefined)
    assert.equal(notice.querySelectorAll('*').length, 2) // the paragraph and the link
    assert.equal(notice.textContent.trim(), 'Tom & Jerry  See the Site Health Info.')
    const link = notice.querySelector('a');
    assert.deepEqual([...link.attributes].map(({ name, value }) => `${name}=${value}`).sort(), [
        'class=x', 'data-expand=#card', 'href=/wp-admin/site-health.php?tab=debug', 'rel=noopener noreferrer', 'target=_blank',
    ])
});

test('a notice the script adds keeps the tags a notice of PHP keeps', () => {
    const { window } = loadAdmin({ html: MESSAGE });
    window.scrollTo = () => {};
    window.GLSR.Notice.error('<strong onclick="window.ran = 1">a</strong><br><code id="x">b</code> <em>c</em> <mark style="color:red">d</mark> <span class="s" title="t">e</span> <a href="/x"><strong>f</strong><img src=x onerror="window.ran = 1"></a> <u>g</u><constructor>h</constructor>')
    const p = window.document.querySelector('#glsr-notices .notice-error p');
    assert.equal(p.innerHTML, '<strong>a</strong><br><code>b</code> <em>c</em> <mark>d</mark> <span class="s">e</span> <a href="/x"><strong>f</strong></a> gh')
    assert.equal(window.ran, undefined)
});

test('a link that is not http or https is shown as its text', () => {
    const { window } = loadAdmin({ html: MESSAGE });
    window.scrollTo = () => {};
    for (const href of ['javascript:alert(1)', ' JaVaScRiPt:alert(1)', 'java\tscript:alert(1)', 'data:text/html,x', 'vbscript:x', 'http://[bad']) {
        window.GLSR.Notice.error(`before <a href="${href}">link</a> after`)
        const notice = window.document.querySelector('#glsr-notices .notice-error');
        assert.equal(notice.querySelector('a'), null, href)
        assert.equal(notice.textContent, 'before link after', href)
    }
    window.GLSR.Notice.error('<a>no href</a> <a href="https://example.org/x">kept</a>')
    assert.equal(window.document.querySelectorAll('#glsr-notices a').length, 1)
    assert.equal(window.document.querySelector('#glsr-notices a').getAttribute('href'), 'https://example.org/x')
});

// views/partials/notices/license-premium.php on the review list, where the notice shows.
test('the install link of the premium notice asks the store to connect, on a screen that is not Settings', async () => {
    const { window } = loadAdmin({
        before: `document.body.className = 'edit-php post-type-site-review'; window.sent = []; window.fetch = (url) => { window.sent.push(String(url)); return new Promise(() => {}); };`,
        html: '<div class="glsr-notice glsr-notice-banner" data-notice="license-premium"><a href="https://example.org/wp-admin/edit.php?post_type=site-review&page=glsr-settings" data-glsr-premium-install>Install Site Reviews Premium</a></div>',
    });
    window.document.querySelector('a[data-glsr-premium-install]').click()
    await new Promise(resolve => setTimeout(resolve, 20));
    assert.equal(window.sent.length, 1)
    assert.ok(window.sent[0].endsWith('/site-reviews/v1/premium/connect'))
});
