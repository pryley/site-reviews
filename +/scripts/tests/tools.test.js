const assert = require('node:assert/strict');
const { test } = require('node:test');
const { loadAdmin } = require('./harness.js');

// Values that cross the jsdom realm are compared as JSON.
const plain = (value) => JSON.parse(JSON.stringify(value));

// The buttons of views/pages/tools/general/import-reviews.php and views/integrations/woocommerce/tools/import-product-reviews.php.
const HTML = `
<div id="wpwrap">
    <hr class="wp-header-end">
    <form id="csv-import">
        <input type="hidden" name="site-reviews[_action]" value="import-reviews">
        <button type="submit" data-ajax-import data-per_page="50">Import Reviews</button>
    </form>
    <form id="product-import">
        <input type="hidden" name="site-reviews[_action]" value="import-product-reviews">
        <button type="submit" data-ajax-import data-args='{"source":"woocommerce"}' data-per_page="50">Import Reviews</button>
    </form>
    <form id="product-ratings">
        <input type="hidden" name="site-reviews[_action]" value="migrate-product-ratings">
        <button type="submit" data-ajax-click data-args='{"source":"woocommerce-ratings","stage":1}' data-route="import">Migrate Product Ratings</button>
    </form>
</div>`;

// the Tools page's body class, and a fetch that keeps each request and answers an import of one review
const BEFORE = `
document.body.className = 'site-review_page_glsr-tools';
window.sent = [];
window.fetch = async (url, options = {}) => {
    window.sent.push({ url: String(url), options });
    const json = (window.answers || { 1: { total: 1 }, 2: { imported: 1 } })[options.body.get('stage')] || {};
    if (window.refused === options.body.get('stage')) { // the web server answers in place of WordPress
        return { headers: { get: () => 'text/html' }, json: async () => { throw new SyntaxError('Unexpected token <') }, ok: false, status: 500, statusText: '' };
    }
    if (window.hold === options.body.get('stage')) {
        await new Promise(() => {}) // this stage never answers
    }
    if (window.untilAborted === options.body.get('stage')) { // this stage answers only when its request is given up
        await new Promise((resolve, reject) => options.signal.addEventListener('abort', () => reject(Object.assign(new Error('The operation was aborted.'), { name: 'AbortError' }))))
    }
    const status = (window.statuses || {})[options.body.get('stage')] || 200;
    return { headers: { get: () => 'application/json' }, json: async () => json, ok: status < 400, status, statusText: '' };
};`;

// click the form's button and wait for `count` requests; `answers` is what each stage answers
const click = async (selector, count, answers) => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    window.answers = answers;
    window.document.querySelector(`${selector} button`).click()
    for (let i = 0; i < 100 && window.sent.length < count; i++) {
        await new Promise(resolve => setTimeout(resolve, 10))
    }
    return plain([...window.sent].map(({ options, url }) => ({
        errors: Object.fromEntries([...options.body.entries()].filter(([key]) => key.startsWith('errors'))),
        source: options.body.get('source'),
        stage: options.body.get('stage'),
        url: new URL(url).pathname,
    })));
};

test('the CSV import sends no source, which the import route reads as csv', async () => {
    const sent = await click('#csv-import', 3);
    assert.deepEqual(sent.map(({ stage }) => stage), ['1', '2', '4'])
    assert.ok(sent.every(({ source }) => null === source))
});

test('an import sends the source of its data-args with every stage', async () => {
    const sent = await click('#product-import', 3);
    assert.deepEqual(sent.map(({ stage }) => stage), ['1', '2', '4'])
    assert.ok(sent.every(({ source }) => 'woocommerce' === source))
});

test('a tool button sends its data-args to its route', async () => {
    const sent = await click('#product-ratings', 1);
    assert.deepEqual(sent, [{ errors: {}, source: 'woocommerce-ratings', stage: '1', url: '/wp-json/site-reviews/v1/reviews/import' }])
});

test('an import sends the warnings of stage 1 to stage 4 under their keys', async () => {
    const errors = { date: 'Incorrect date format', rating: 'Empty or invalid rating' };
    const sent = await click('#csv-import', 3, { 1: { errors, skipped: 2, total: 1 }, 2: { imported: 1 } });
    assert.deepEqual(sent[2].errors, { 'errors[date]': errors.date, 'errors[rating]': errors.rating })
});

// jsdom has no object URLs and follows no link: keep the file and the name of a download
const DOWNLOAD = `
window.scrollTo = () => {};
window.URL.createObjectURL = (blob) => { window.blob = blob; return 'blob:rows' };
window.URL.revokeObjectURL = () => {};
HTMLAnchorElement.prototype.click = function () { window.downloaded = this.download };`;

const encode = (text) => Buffer.from(text).toString('base64');

// the notice of stage 4 with its link to the rows to fix
const LINK = '<div class="notice"><p><a class="glsr-import-rows" href="#">Download the rows to fix</a></p></div>';

// run an import to the end and return its window
const finish = async (selector, answers) => {
    const { window } = loadAdmin({ before: BEFORE + DOWNLOAD, html: HTML });
    window.answers = answers;
    window.document.querySelector(`${selector} button`).click()
    for (let i = 0; i < 100 && !window.document.querySelector('#glsr-notices .notice'); i++) {
        await new Promise(resolve => setTimeout(resolve, 10))
    }
    return window;
};

test('the link of the import result downloads the rows of stages 1 and 2 after a BOM and the header', async () => {
    const window = await finish('#csv-import', {
        1: { fixable: 1, header: encode('date,rating\n'), rows: encode('yesterday,5\n'), skipped: 1, total: 2 },
        2: { failed: 1, fixable: 1, rows: encode('15/01/2024,5\n'), skipped: 1 },
        4: { notices: LINK },
    });
    const link = window.document.querySelector('#glsr-notices .glsr-import-rows');
    link.dispatchEvent(new window.MouseEvent('click', { bubbles: true, cancelable: true }))
    const file = Buffer.from(await new Promise(resolve => { // jsdom's Blob has no arrayBuffer()
        const reader = new window.FileReader();
        reader.onload = () => resolve(reader.result);
        reader.readAsArrayBuffer(window.blob)
    }));
    assert.equal(window.sent.at(-1).options.body.get('fixable'), '2')
    assert.equal(window.downloaded, 'reviews-to-fix.csv')
    assert.deepEqual([...file.subarray(0, 3)], [0xEF, 0xBB, 0xBF])
    assert.equal(file.subarray(3).toString(), 'date,rating\nyesterday,5\n15/01/2024,5\n')
});

test('an import whose stages return no rows as text sends no rows to fix', async () => {
    const window = await finish('#product-import', { 1: { total: 1 }, 2: { failed: 1, rows: [], skipped: 1 }, 4: { notices: LINK } });
    assert.equal(window.sent.at(-1).options.body.get('fixable'), '0')
});

// run the CSV import up to stage 4, which never answers, and return what the progress bar says
const progressText = async (answers) => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    window.answers = answers;
    window.hold = '4';
    window.document.querySelector('#csv-import button').click()
    for (let i = 0; i < 100 && window.sent.length < 4; i++) {
        await new Promise(resolve => setTimeout(resolve, 10))
    }
    return window.document.querySelector('.glsr-progress__status').textContent;
};

test('the progress bar fills in a message with one unnumbered placeholder', async () => {
    const text = await progressText({ 1: { total: 1 }, 2: { attachments: 1, imported: 1 }, 3: { imported: 1, message: 'Imported %d images' } });
    assert.equal(text, 'Imported 1 images')
});

test('the progress bar fills in a message with numbered placeholders', async () => {
    const text = await progressText({ 1: { total: 1 }, 2: { attachments: 3, imported: 1 }, 3: { imported: 1, message: 'Imported %1$d of %2$d' } });
    assert.equal(text, 'Imported 3 of 3')
});

test('the progress bar keeps saying it is cancelling after Cancel', async () => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    window.answers = { 1: { total: 1 } };
    window.hold = '4';
    window.untilAborted = '2';
    window.document.querySelector('#csv-import button').click()
    for (let i = 0; i < 100 && window.sent.length < 2; i++) {
        await new Promise(resolve => setTimeout(resolve, 10))
    }
    window.document.querySelector('#csv-import [data-ajax-cancel]').click()
    for (let i = 0; i < 100 && window.sent.length < 3; i++) {
        await new Promise(resolve => setTimeout(resolve, 10))
    }
    assert.equal(window.document.querySelector('.glsr-progress__status').textContent, 'Cancelling, please wait...')
});

test('an upload the server refuses shows the upload size message', async () => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    window.refused = '1';
    window.scrollTo = () => {};
    window.document.querySelector('#csv-import button').click()
    await new Promise(resolve => setTimeout(resolve, 200));
    assert.equal(window.document.querySelector('#glsr-notices .notice-error').textContent, 'Your server restricts file uploads to less than 2 MB in size.')
});

test('the progress bar takes the width of its button when WordPress says the window was resized', async () => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    const button = window.document.querySelector('#csv-import button');
    let width = 300;
    Object.defineProperty(button, 'offsetWidth', { get: () => width }) // jsdom lays nothing out
    window.answers = { 1: { total: 1 } };
    window.hold = '2';
    button.click()
    for (let i = 0; i < 100 && window.sent.length < 2; i++) {
        await new Promise(resolve => setTimeout(resolve, 10))
    }
    const bar = button.querySelector('.glsr-progress__bar');
    assert.equal(bar.style.width, '300px')
    width = 200;
    window.jQuery(window.document).trigger('wp-window-resized') // as wp-admin/js/common.js does
    assert.equal(bar.style.width, '200px')
});

test('a file the import refuses shows no upload size message', async () => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    window.answers = { 1: { errors: [], notices: '', skipped: 0, total: 0 } }; // a failed command with no notice of its own
    window.statuses = { 1: 400 };
    window.scrollTo = () => {};
    window.document.querySelector('#csv-import button').click()
    await new Promise(resolve => setTimeout(resolve, 200));
    assert.equal(window.document.querySelector('#glsr-notices .notice-error'), null)
});

// views/pages/tools/index.php with the System Info tab first, which makes it the tab of the address.
const TABS = `
<div class="wrap">
    <hr class="wp-header-end">
    <nav class="glsr-nav-tab-wrapper nav-tab-wrapper">
        <a class="glsr-nav-tab nav-tab" data-id="system-info" href="?page=glsr-tools&tab=system-info">System Info</a>
        <a class="glsr-nav-tab nav-tab" data-id="general" href="?page=glsr-tools&tab=general">General</a>
    </nav>
    <div class="glsr-nav-view ui-tabs-hide" id="system-info">
        <form><textarea>Loading, please wait...</textarea><button disabled type="submit">Download System Info</button></form>
    </div>
    <div class="glsr-nav-view ui-tabs-hide" id="general"></div>
    <input type="hidden" name="_active_tab">
</div>`;

// jsdom has no ResizeObserver, which the tabs need; the fetch answers the System Info route
const TABS_BEFORE = `
document.body.className = 'site-review_page_glsr-tools';
window.ResizeObserver = class { observe () {} };
window.fetch = async () => ({ headers: { get: () => 'application/json' }, json: async () => ({ system_info: '[PLUGIN]' }), ok: true, status: 200, statusText: 'OK' });`;

test('the System Info tab loads its report when the page opens on it', async () => {
    const { window } = loadAdmin({ before: TABS_BEFORE, html: TABS });
    const view = window.document.querySelector('#system-info');
    for (let i = 0; i < 100 && view.querySelector('button').disabled; i++) {
        await new Promise(resolve => setTimeout(resolve, 10))
    }
    assert.equal(view.querySelector('textarea').value, '[PLUGIN]')
    assert.equal(view.querySelector('button').disabled, false)
});
