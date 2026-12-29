const assert = require('node:assert/strict');
const { test } = require('node:test');
const { loadAdmin } = require('./harness.js');

// the markup of views/partials/flyoutmenu.php that the module reads
const HTML = `
<div id="glsr-flyout" class="glsr-flyout">
    <div class="glsr-flyout__items">
        <a href="#one" class="glsr-flyout__button glsr-flyout__item"></a>
        <a href="#two" class="glsr-flyout__button glsr-flyout__item"></a>
        <a href="#three" class="glsr-flyout__button glsr-flyout__item"></a>
    </div>
    <a href="#" class="glsr-flyout__button glsr-flyout__mascot"></a>
</div>`;

test('the flyout menu opens from the bottom and closes from the top', () => {
    const { document } = loadAdmin({ html: HTML }).window;
    const delays = () => [...document.querySelectorAll('.glsr-flyout__item')].map(item => item.style.transitionDelay);
    const menu = document.querySelector('#glsr-flyout');
    const mascot = document.querySelector('.glsr-flyout__mascot');
    mascot.click()
    assert.equal(menu.classList.contains('is-open'), true)
    assert.deepEqual(delays(), ['60ms', '30ms', '0ms'])
    mascot.click()
    assert.equal(menu.classList.contains('is-open'), false)
    assert.deepEqual(delays(), ['0ms', '30ms', '60ms'])
});
