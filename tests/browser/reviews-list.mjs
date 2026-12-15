/**
 * The review list: the status, pin and verify toggles, the filter dropdown, the Screen Options
 * filter checkboxes and quick edit, as a user sees them.
 *
 * Needs wp-env running. Run: npm run test:browser -- reviews-list
 */
import { ENGINE, adminUrl, createReview, deleteReview, launch, login, pageErrorsOf, reporter, restRequest } from './harness.mjs';

const { assert, done, equal, info } = reporter();


const browser = await launch();
const context = await browser.newContext({ viewport: { height: 900, width: 1280 } });
const page = await context.newPage();
const errors = pageErrorsOf(page);
await login(page);
const LIST = adminUrl('edit.php?post_type=site-review');
const row = id => page.locator(`#post-${id}`);
const toggleFilters = () => page.waitForResponse(response => decodeURIComponent(response.url()).includes('/wp/v2/users/me')); // the preference is saved through WordPress's users route
const created = [];
const FILTERS = 'edit_site-review_filters'; // the user meta of the Screen Options filter checkboxes
const filterName = 'author';
let filtersBefore;

try {
    // a new user has the rating filter alone
    filtersBefore = (await restRequest(context, 'GET', '/wp/v2/users/me', { context: 'edit' })).meta[FILTERS];
    await restRequest(context, 'POST', '/wp/v2/users/me', { meta: { [FILTERS]: [...new Set([...filtersBefore, filterName])] } });
    const approved = await createReview(context, { content: 'An approved probe review.', title: 'Approved probe' });
    created.push(approved.id);
    const pending = await createReview(context, { content: 'A pending probe review.', pending: true, title: 'Pending probe' });
    created.push(pending.id);
    await page.goto(LIST);

    // the status toggle
    assert(await row(pending.id).evaluate(el => el.classList.contains('status-pending')), 'the pending review\'s row carries status-pending');
    const countsBefore = await page.locator('ul.subsubsub').innerHTML();
    await row(pending.id).hover();
    await row(pending.id).locator('a[data-toggle-status]', { hasText: 'Approve' }).first().click({ force: true });
    await page.waitForFunction(id => document.getElementById(`post-${id}`)?.classList.contains('status-publish'), pending.id);
    assert(true, 'approving from the row actions turns the row into status-publish');
    assert(await page.locator('ul.subsubsub').innerHTML() !== countsBefore, 'the status counts above the table are redrawn');

    // the pin and verify toggles
    const pin = row(approved.id).locator('td.column-is_pinned i.glsr-list-table__pin');
    const wasPinned = await pin.evaluate(el => el.classList.contains('is-pinned'));
    await pin.click();
    await page.waitForFunction(([id, before]) => {
        const el = document.querySelector(`#post-${id} td.column-is_pinned i.glsr-list-table__pin`);
        return el && !el.classList.contains('spinner') && el.classList.contains('is-pinned') !== before;
    }, [approved.id, wasPinned]);
    assert(true, 'clicking the pin icon toggles the is-pinned class');
    const pinNotice = await page.locator('#glsr-notices .notice').first().innerText({ timeout: 3000 }).catch(() => '');
    assert(pinNotice.includes(wasPinned ? 'unpinned' : 'pinned'), 'and shows its notice');

    // a status change the server refuses
    await page.route(url => decodeURIComponent(url.href).includes(`reviews/${approved.id}/status`), route => route.fulfill({
        body: JSON.stringify({ code: 'glsr_status_failed', message: 'The status could not be changed.' }),
        contentType: 'application/json',
        status: 500,
    }));
    await row(approved.id).hover();
    await row(approved.id).locator('a[data-toggle-status]', { hasText: 'Unapprove' }).first().click({ force: true });
    const statusNotice = await page.locator('#glsr-notices .notice-error').first().innerText({ timeout: 3000 }).catch(() => '');
    assert(statusNotice.includes('The status could not be changed.'), 'a status change that fails shows the error');
    assert(await row(approved.id).evaluate(el => el.classList.contains('status-publish')), 'and leaves the row as it was');
    await page.unrouteAll();
    const verify = row(approved.id).locator('td.column-is_verified i.glsr-list-table__verify');
    if (await verify.count()) {
        const wasVerified = await verify.evaluate(el => el.classList.contains('is-verified'));
        await verify.click();
        await page.waitForFunction(([id, before]) => {
            const el = document.querySelector(`#post-${id} td.column-is_verified i.glsr-list-table__verify`);
            return el && !el.classList.contains('spinner') && el.classList.contains('is-verified') !== before;
        }, [approved.id, wasVerified]);
        assert(true, 'clicking the verify icon toggles the is-verified class');
    } else {
        // the site-reviews/verification/enabled filter is off until a snippet or addon turns it on
        info('the verify icon is not clickable on this site');
    }

    // the author filter: a searchable dropdown of ours, where rating and category are native selects
    const filter = page.locator(`#glsr-filter-by-${filterName}`);
    await filter.locator('.glsr-filter__selected').dispatchEvent('mousedown');
    await page.waitForFunction(name => 'true' === document.querySelector(`#glsr-filter-by-${name}`)?.getAttribute('aria-expanded'), filterName);
    const options = filter.locator('.glsr-filter__results > span');
    assert(await options.count() >= 1, `opening the ${filterName} filter lists its options`);
    const chosen = options.last();
    const chosenId = await chosen.getAttribute('data-id');
    await chosen.dispatchEvent('mousedown');
    equal(await filter.locator('.glsr-filter__value').inputValue(), chosenId, 'choosing an option sets the filter\'s value');
    assert('false' === await filter.getAttribute('aria-expanded'), 'and closes the dropdown');
    await filter.locator('.glsr-filter__selected').dispatchEvent('mousedown');
    await page.waitForFunction(name => 'true' === document.querySelector(`#glsr-filter-by-${name}`)?.getAttribute('aria-expanded'), filterName);
    await page.click('#post-search-input');
    await page.waitForTimeout(100); // the filter moves the focus 10ms after the click
    assert('false' === await filter.getAttribute('aria-expanded'), 'a click in the search box closes the open dropdown');
    equal(await page.evaluate(() => document.activeElement.id), 'post-search-input', 'and the focus stays in the search box');

    // Enter while the filter is searching
    await filter.locator('.glsr-filter__selected').dispatchEvent('mousedown');
    const search = filter.locator('.glsr-filter__search');
    await search.fill('adm');
    await filter.locator('.glsr-filter__results > span[data-id="1"]').waitFor();
    const selectedBefore = (await filter.locator('.glsr-filter__selected').innerText()).trim();
    await search.press('ArrowDown');
    await page.route(url => decodeURIComponent(url.href).includes('/site-reviews/v1/search/'), () => {}); // the next search never answers
    await search.pressSequentially('i');
    await filter.locator('.glsr-filter__results [data-searching]').waitFor();
    await search.press('Enter');
    equal((await filter.locator('.glsr-filter__selected').innerText()).trim(), selectedBefore, 'Enter while the filter is searching chooses nothing');
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await search.press('Escape');

    // the Screen Options filter checkboxes
    await page.click('.glsr-screen-meta__toggle[aria-controls="screen-options-wrap"]'); // our header holds the Screen Options toggle
    const checkbox = page.locator(`.enable-filter-tog[value="${filterName}"]`);
    assert(await checkbox.isChecked(), `the ${filterName} filter is enabled in Screen Options`);
    await Promise.all([toggleFilters(), checkbox.uncheck()]);
    assert(await filter.evaluate(el => el.classList.contains('hidden')), 'unticking it hides the dropdown');
    await page.reload();
    assert(0 === await page.locator(`#glsr-filter-by-${filterName}:visible`).count(), 'the dropdown stays hidden after a reload');
    await page.click('.glsr-screen-meta__toggle[aria-controls="screen-options-wrap"]');
    await Promise.all([toggleFilters(), page.locator(`.enable-filter-tog[value="${filterName}"]`).check()]);
    await page.reload();
    assert(1 === await page.locator(`#glsr-filter-by-${filterName}:visible`).count(), 'ticking it again brings the dropdown back');

    // quick edit, on a page that is ready late: the deferred script after ours takes 300ms to arrive
    if (await page.locator('script[src*="admin-compat.js"]').count()) {
        await page.route(url => url.pathname.endsWith('/admin-compat.js'), async route => {
            await new Promise(resolve => setTimeout(resolve, 300));
            await route.continue();
        });
    } else {
        info('Compatibility Mode is off, so no deferred script follows ours and the page is not ready late');
    }
    await page.reload();
    await page.unrouteAll({ behavior: 'wait' });
    await row(approved.id).hover();
    await row(approved.id).locator('.editinline').click({ force: true });
    await page.waitForFunction(() => document.querySelector(':is(#inline-edit, .inline-editor) [data-name="post_content"]')?.value?.length > 0);
    equal(await page.inputValue('.inline-editor [data-name="post_content"]'), 'An approved probe review.', 'quick edit fills the content field from the row');
    assert(null !== await page.$('.inline-editor [name="_response"]'), 'quick edit has the response field');
    const response = page.locator('.inline-editor [name="_response"]');
    await response.click();
    await page.keyboard.type('one');
    await page.keyboard.press('Enter');
    await page.keyboard.type('two');
    await page.waitForTimeout(300); // a save would have closed the row by now
    equal(await response.inputValue().catch(() => 'the row was saved'), 'one\ntwo', 'Enter in the response field starts a new line');
    await page.click('.inline-editor .cancel');

    equal(errors, [], 'the page logged no script error');
} finally {
    for (const id of created) {
        await deleteReview(context, id);
    }
    if (filtersBefore) {
        await restRequest(context, 'POST', '/wp/v2/users/me', { meta: { [FILTERS]: filtersBefore } });
    }
    await browser.close();
}
done(`The review list behaves in ${ENGINE}`);
