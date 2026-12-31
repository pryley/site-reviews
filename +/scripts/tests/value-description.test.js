const assert = require('node:assert/strict');
const { test } = require('node:test');
const { loadAdmin } = require('./harness.js');

const BEFORE = "document.body.className = 'site-review_page_glsr-settings';";

// two settings as SettingField builds them
const HTML = `
<form class="glsr-form"><table><tbody>
    <tr class="glsr-setting-field">
        <th scope="row"><label for="key">API Key</label></th>
        <td>
            <span class="wp-pwd"><input type="text" id="key" name="key" value="abc"></span>
            <p class="description" data-value="">Enter your key.</p>
            <p class="description" data-value="abc">This key works.</p>
        </td>
    </tr>
    <tr class="glsr-setting-field">
        <th scope="row"><label for="assignment">Review Assignment</label></th>
        <td>
            <select id="assignment" name="assignment">
                <option value="">None</option>
                <option value="loose">Loose</option>
                <option value="strict" selected>Strict</option>
            </select>
            <p class="description">Always shown.</p>
            <p class="description" data-value="loose">Loose description.</p>
            <p class="description hidden" data-value="strict">Strict description.</p>
        </td>
    </tr>
</tbody></table></form>`;

const shown = (document, row = 1) => [...document.querySelectorAll('tr')[row].querySelectorAll('.description:not(.hidden)')].map(el => el.textContent);

test('a setting shows the description of the option that its select holds', () => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    const { document } = window;
    const select = document.querySelector('select');
    const choose = value => {
        select.value = value;
        select.dispatchEvent(new window.Event('change', { bubbles: true }))
    };
    assert.deepEqual(shown(document), ['Always shown.', 'Strict description.']) // the markup is corrected on load
    choose('loose')
    assert.deepEqual(shown(document), ['Always shown.', 'Loose description.'])
    choose('')
    assert.deepEqual(shown(document), ['Always shown.']) // an option without a description
});

test('a key shows the status of its saved value until the value changes', () => {
    const { window } = loadAdmin({ before: BEFORE, html: HTML });
    const { document } = window;
    const input = document.querySelector('#key');
    const type = value => {
        input.value = value;
        input.dispatchEvent(new window.Event('input', { bubbles: true }))
    };
    assert.deepEqual(shown(document, 0), ['This key works.'])
    type('abcd')
    assert.deepEqual(shown(document, 0), []) // a value that isn't saved
    type('')
    assert.deepEqual(shown(document, 0), ['Enter your key.'])
    type('abc')
    assert.deepEqual(shown(document, 0), ['This key works.'])
});
