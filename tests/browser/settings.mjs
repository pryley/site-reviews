/**
 * The Settings page: the tabs, a dependent field, a textarea's tag select, test email dialog and
 * reset button, the Strings tab's search and rows, and the License Key field's show/hide toggle, as
 * a user sees them. Nothing is saved and no email is sent.
 *
 * Needs wp-env running. Run: npm run test:browser -- settings
 */
import { ENGINE, adminUrl, launch, login, pageErrorsOf, reporter } from './harness.mjs';

const { assert, done, equal, info } = reporter();

const browser = await launch();
const context = await browser.newContext({ viewport: { height: 900, width: 1280 } });
const page = await context.newPage();
const errors = pageErrorsOf(page);
await login(page);
const SETTINGS = adminUrl('edit.php?post_type=site-review&page=glsr-settings');
const tab = id => page.locator(`a.glsr-tabs__tab[data-id="${id}"]`);
const radio = (field, value) => page.locator(`input[type="radio"][name$="[${field}]"][value="${value}"]`);
const rowOf = field => page.locator('.glsr-setting-field').filter({ has: page.locator(`[name$="[${field}]"]`) }).first();

try {
    await page.goto(`${SETTINGS}&tab=general`);

    // the tabs
    assert(await tab('general').evaluate(el => el.classList.contains('nav-tab-active')), 'General is the active tab');
    await tab('reviews').click();
    assert(await tab('reviews').evaluate(el => el.classList.contains('nav-tab-active')), 'clicking Reviews makes it the active tab');
    assert(await page.locator('#reviews').isVisible() && await page.locator('#general').isHidden(), 'and shows its view in place of General\'s');
    assert(page.url().includes('tab=reviews'), 'the address carries the tab');
    await page.reload();
    assert(await tab('reviews').evaluate(el => el.classList.contains('nav-tab-active')), 'the tab survives a reload');
    await tab('general').click();

    // a dependent field
    const message = rowOf('request_verification_message');
    const wasYes = await radio('request_verification', 'yes').isChecked();
    await radio('request_verification', 'no').check();
    assert(await message.evaluate(el => el.classList.contains('hidden')), 'the verification template hides while Request Verification is No');
    await radio('request_verification', 'yes').check();
    assert(!await message.evaluate(el => el.classList.contains('hidden')), 'and shows when it is Yes');

    // the tag select
    const editor = message.locator('.glsr-textarea-editor');
    const textarea = editor.locator('textarea');
    const inserter = editor.locator('.glsr-textarea-editor__toolbar select');
    const tag = await inserter.locator('option').nth(1).getAttribute('value');
    const before = await textarea.inputValue();
    await textarea.click();
    await textarea.evaluate(el => el.setSelectionRange(5, 5));
    await inserter.focus(); // the textarea loses the focus as it does on a click
    await inserter.selectOption(tag);
    equal(await textarea.inputValue(), `${before.slice(0, 5)}{${tag}}${before.slice(5)}`, `the tag select inserts {${tag}} at the cursor`);
    equal(await inserter.inputValue(), '', 'and shows its first option again');
    assert(await textarea.evaluate(el => el === document.activeElement), 'and the textarea has the focus');
    await inserter.selectOption(tag);
    assert((await textarea.inputValue()).includes(`{${tag}}{${tag}}`), 'the same tag inserts a second time');

    // the test email dialog
    const from = page.locator('input[name$="[notification_from]"]');
    const fromBefore = await from.inputValue();
    const send = editor.locator('button.glsr-textarea-editor__test');
    const dialog = page.locator('dialog.glsr-test-email');
    const to = dialog.locator('input[type="email"]');
    const submit = dialog.locator('button[type="submit"]');
    const adminEmail = await page.locator('#glsr-test-email-dialog').evaluate(el => el.content.querySelector('input').value);
    await from.fill('');
    await send.click();
    equal(await to.inputValue(), adminEmail, 'the test email dialog opens with the admin email while Send Emails From is empty');
    assert(await to.evaluate(el => el === document.activeElement), 'and its Send to field has the focus');
    await page.keyboard.press('Escape');
    assert(0 === await dialog.count(), 'Escape closes it');
    assert(await send.evaluate(el => el === document.activeElement), 'and gives the focus back to its button');
    await from.fill('from@example.org');
    await send.click();
    equal(await to.inputValue(), 'from@example.org', 'it opens with the unsaved address of Send Emails From');
    await to.fill('someone');
    assert(await submit.isDisabled(), 'its send button is disabled until the address is valid');
    await to.fill('someone@example.org');
    assert(await submit.isEnabled(), 'and enabled once it is');
    // the route is answered here so no email is sent
    const isTestRoute = url => decodeURIComponent(url.href).includes('/site-reviews/v1/plugin/emails/verification/test');
    let answer = { json: { message: 'The email could not be sent.' }, status: 400 };
    let sent = null;
    await page.route(isTestRoute, route => {
        sent = route.request().postDataJSON();
        return route.fulfill(answer);
    });
    await submit.click();
    await dialog.locator('.components-notice.is-error').waitFor();
    equal(await dialog.locator('.components-notice.is-error').innerText(), 'The email could not be sent.', 'a test that fails shows why in the dialog');
    equal(JSON.stringify(sent), JSON.stringify({ message: await textarea.inputValue(), to: 'someone@example.org' }), 'the request has the template as it is in the editor and the address');
    answer = { json: { message: 'Test email sent to someone@example.org.' } };
    await submit.click();
    await page.locator('#glsr-notices .notice-success').waitFor();
    assert(0 === await dialog.count(), 'a test that is sent closes the dialog');
    equal(await page.locator('#glsr-notices .notice-success p').innerText(), 'Test email sent to someone@example.org.', 'and shows its notice on the page');
    await page.unroute(isTestRoute);
    await from.fill(fromBefore);

    // a reset button
    const reset = page.locator('#general .glsr-setting-field:not(.hidden) button.glsr-textarea-editor__reset').first();
    if (await reset.count()) {
        const target = reset.locator('xpath=ancestor::div[contains(concat(" ", @class, " "), " glsr-textarea-editor ")]').locator('textarea');
        await target.fill('changed by the browser suite');
        await reset.click();
        equal(await target.inputValue(), await reset.getAttribute('data-default'), 'a reset button restores the textarea\'s default');
        if ('chromium' === ENGINE) { // Playwright's WebKit undoes the text typed before the reset in the same step
            await page.keyboard.press('ControlOrMeta+z');
            equal(await target.inputValue(), 'changed by the browser suite', 'and undo brings the changed text back');
        }
    } else {
        info('no reset button in a visible row of the General tab');
    }
    if (!wasYes) {
        await radio('request_verification', 'no').check(); // the form is never submitted; this keeps the page as it was
    }

    // the Strings tab
    await tab('strings').click();
    const strings = page.locator('#glsr-search-translations');
    const rows = page.locator('.glsr-strings__table tbody tr');
    const rowsBefore = await rows.count();
    await strings.locator('.glsr-search__input').fill('Submit');
    await strings.locator('.glsr-search__results span').first().waitFor();
    await strings.locator('.glsr-search__results span').first().click();
    equal(await rows.count(), rowsBefore + 1, 'choosing a search result adds a row to the strings table');
    equal(await strings.locator('.glsr-search__input').inputValue(), 'Submit', 'and leaves the term in the search box');
    await rows.last().locator('a.delete').dispatchEvent('click');
    await page.waitForFunction(count => document.querySelectorAll('.glsr-strings__table tbody tr').length === count, rowsBefore);
    equal(await rows.count(), rowsBefore, 'its delete link removes the row');
    await strings.locator('.glsr-search__input').fill('Submit');
    await strings.locator('.glsr-search__results span').first().waitFor();
    await strings.locator('.glsr-search__input').fill('');
    await page.waitForTimeout(500); // the search waits 200ms after the last key
    assert(await strings.locator('.glsr-search__results').isHidden(), 'emptying the search box closes its results');
    assert(await page.evaluate(() => !document.body.classList.contains('glsr-focus')), 'and the strings table is not dimmed');

    // the License Key field's show/hide toggle
    await tab('general').click();
    const license = page.locator('#glsr-premium-license');
    if (await license.locator('.wp-pwd button').count()) {
        const icon = license.locator('.wp-pwd button .dashicons');
        const hiddenBefore = await icon.evaluate(el => el.classList.contains('dashicons-hidden'));
        await license.locator('.wp-pwd button').click();
        assert(hiddenBefore !== await icon.evaluate(el => el.classList.contains('dashicons-hidden')), 'the show/hide button swaps its icon');
        // Verify draws the row again; the route is answered here with the row as it is, so no key is checked
        if (await license.locator('[data-action="verify"]').count()) {
            const html = await license.evaluate(el => el.outerHTML);
            await page.route(url => decodeURIComponent(url.href).includes('/site-reviews/v1/premium/license'), route => route.fulfill({ json: { html } }));
            await license.evaluate(el => (el.dataset.probe = 'before'));
            await license.locator('[data-action="verify"]').click();
            await page.waitForFunction(() => !document.querySelector('#glsr-premium-license').dataset.probe);
            await page.unrouteAll({ behavior: 'ignoreErrors' });
            await page.locator('#glsr-premium-license .wp-pwd button').hover();
            const tooltip = await page.locator('#glsr-premium-license .glsr-tooltip:popover-open').innerText({ timeout: 3000 }).catch(() => '');
            assert(tooltip.length > 0, 'the show/hide button has its tooltip after the row is drawn again');
        } else {
            info('the License Key row has no Verify button on this site');
        }
    } else {
        info('no License Key field on this site');
    }

    // a colour picker: core has no colour setting of its own
    info(`${await page.locator('.glsr-setting-field input.color-picker-hex').count()} colour fields on the Settings page`);

    equal(errors, [], 'the page logged no script error');
} finally {
    await browser.close();
}
done(`The Settings page behaves in ${ENGINE}`);
