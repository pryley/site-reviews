const assert = require('node:assert/strict');
const fs = require('fs');
const path = require('path');
const { test } = require('node:test');
const { loadAdmin } = require('./harness.js');

// the search box of views/pages/settings/strings.php and of views/partials/editor/metabox-assigned-posts.php
const STRINGS = `
<div class="glsr-strings">
    <div class="glsr-search glsr-search--box" id="glsr-search-translations">
        <input type="search" class="glsr-search__input">
        <div class="glsr-search__results" data-prefix="site_reviews"></div>
    </div>
    <table class="glsr-strings__table"><tbody></tbody></table>
</div>
<template id="tmpl-glsr-string-single"><tr><td class="glsr-strings__custom"><input name="site_reviews[settings][strings][{{ data.index }}][id]" data-id value="{{ data.id }}"></td></tr></template>`;

const ASSIGNED = `
<div class="glsr-search glsr-search--box" id="glsr-search-posts">
    <input type="search" class="glsr-search__input">
    <div class="glsr-search__results"></div>
    <div class="glsr-search__entries"></div>
    <template><div class="glsr-search__entry"><input type="hidden"><a></a></div></template>
</div>`;

// a fetch that answers every search with window.found
const before = (bodyClass) => `
document.body.className = '${bodyClass}';
window.fetch = async () => ({ headers: { get: () => 'application/json' }, json: async () => window.found, ok: true, status: 200, statusText: 'OK' });`;

const SCREENS = {
    'the Assigned Posts box': { bodyClass: 'post-php post-type-site-review', found: [{ id: 3, title: 'A page', url: '#' }], html: ASSIGNED },
    'the Strings search': { bodyClass: 'site-review_page_glsr-settings', found: [{ id: 'abc', s1: 'Submit', text: 'Submit' }], html: STRINGS },
};

// type the term and wait for the debounced search and its answer
const type = async (window, term) => {
    const input = window.document.querySelector('.glsr-search__input');
    input.value = term;
    input.dispatchEvent(new window.Event('input', { bubbles: true }))
    await new Promise(resolve => setTimeout(resolve, 300));
};

Object.entries(SCREENS).forEach(([name, { bodyClass, found, html }]) => {
    test(`${name} closes its results when the term is emptied`, async () => {
        const { window } = loadAdmin({ before: before(bodyClass), html });
        window.found = found;
        const results = window.document.querySelector('.glsr-search__results');
        await type(window, 'a')
        assert.equal(results.classList.contains('is-active'), true)
        assert.equal(results.children.length, 1)
        await type(window, '')
        assert.equal(results.classList.contains('is-active'), false)
        assert.equal(results.children.length, 0)
        assert.equal(window.document.body.classList.contains('glsr-focus'), false)
    });
});

test('the Strings search keeps its term after a result is added', async () => {
    const { bodyClass, found, html } = SCREENS['the Strings search'];
    const { window } = loadAdmin({ before: before(bodyClass), html });
    window.found = found;
    await type(window, 'Sub')
    window.document.querySelector('.glsr-search__results [data-id]').dispatchEvent(new window.MouseEvent('mousedown', { bubbles: true, cancelable: true }))
    assert.equal(window.document.querySelectorAll('.glsr-strings__table tbody tr').length, 1)
    assert.equal(window.document.querySelector('.glsr-search__results').classList.contains('is-active'), false)
    assert.equal(window.document.querySelector('.glsr-search__input').value, 'Sub')
});

// read the built stylesheet for the rule because jsdom doesn't load one
test('the stylesheet colours the result the arrow keys highlight in a search box', () => {
    const css = fs.readFileSync(path.resolve(__dirname, '../../../assets/styles/admin/admin.css'), 'utf8');
    const rule = css.split('}').find(block => block.includes('.glsr-search--box .glsr-search__results>span:focus')) || '';
    assert.ok(rule.includes('.glsr-search--box .glsr-search__results>span.is-highlighted'))
    assert.ok(rule.includes('background-color:var(--glsr-theme-color)'))
});
