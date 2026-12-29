const assert = require('node:assert/strict');
const { test } = require('node:test');
const { loadAdmin } = require('./harness.js');

const URL = 'https://example.org/wp-admin/edit.php?post_type=site-review&page=glsr-settings';

// the markup of views/pages/settings/index.php that the module reads
const HTML = `
<a class="glsr-tabs__tab nav-tab" href="${URL}&tab=general">General</a>
<a class="glsr-tabs__tab nav-tab" href="${URL}&tab=premium">Premium</a>
<form>
    <input type="hidden" name="_active_tab">
    <div class="glsr-tabs__panel" id="general">
        <div class="notice notice-info inline"><p><a id="inside" href="${URL}&tab=premium&sub=emails">Emails</a></p></div>
        <p><a id="other" href="${URL}&tab=premium">Premium</a></p>
    </div>
    <div class="glsr-tabs__panel ui-tabs-hide" id="premium">
        <ul class="glsr-subsubsub">
            <li><a href="${URL}&tab=premium&sub=actions">Actions</a></li>
            <li><a href="${URL}&tab=premium&sub=emails">Emails</a></li>
        </ul>
        <div class="glsr-tabs__section" id="actions"></div>
        <div class="glsr-tabs__section" id="emails"></div>
    </div>
</form>`;

test('a link in a notice of a tab opens the tab it points to without loading the page', () => {
    const { window } = loadAdmin({ html: HTML, url: `${URL}&tab=general` });
    const { document } = window;
    const click = id => {
        const event = new window.MouseEvent('click', { bubbles: true, cancelable: true });
        document.querySelector(id).dispatchEvent(event)
        return event.defaultPrevented;
    };
    assert.equal(click('#other'), false) // a link outside a notice loads the page
    assert.equal(click('#inside'), true)
    assert.equal(window.location.search, '?post_type=site-review&page=glsr-settings&tab=premium&sub=emails')
    assert.equal(document.querySelector('#general').classList.contains('ui-tabs-hide'), true)
    assert.equal(document.querySelector('#premium').classList.contains('ui-tabs-hide'), false)
    assert.equal(document.querySelector('#actions').classList.contains('ui-tabs-hide'), true)
    assert.equal(document.querySelector('#emails').classList.contains('ui-tabs-hide'), false)
});

test('the Back button returns to the tab the page loaded with', async () => {
    const { window } = loadAdmin({ html: HTML, url: `${URL}&tab=general` });
    const { document } = window;
    document.querySelectorAll('.glsr-tabs__tab')[1].click()
    assert.equal(document.querySelector('#premium').classList.contains('ui-tabs-hide'), false)
    window.history.back()
    await new Promise(resolve => window.addEventListener('popstate', () => setTimeout(resolve, 0), { once: true }));
    assert.equal(window.location.search, '?post_type=site-review&page=glsr-settings&tab=general')
    assert.equal(document.querySelector('#general').classList.contains('ui-tabs-hide'), false)
    assert.equal(document.querySelector('#premium').classList.contains('ui-tabs-hide'), true)
});
