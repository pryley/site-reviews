/**
 * The Tools page: the console, System Info, a tool button and its notice, a card accordion and
 * expand link, the CSV import through its progress bar, and the rollback dialog, as a user sees them.
 *
 * Needs wp-env running. Run: npm run test:browser -- tools
 */
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { ENGINE, adminUrl, launch, login, pageErrorsOf, reporter, wpCli } from './harness.mjs';

const { assert, done, equal, info } = reporter();

const browser = await launch();
const context = await browser.newContext({ viewport: { height: 900, width: 1280 } });
const page = await context.newPage();
const errors = pageErrorsOf(page);
await login(page);
const TOOLS = adminUrl('edit.php?post_type=site-review&page=glsr-tools');
const tab = id => page.locator(`a.glsr-tabs__tab[data-id="${id}"]`);
// a request to one of our routes: PUT and DELETE travel as a POST with the X-HTTP-Method-Override header
const rest = (method, path) => page.waitForResponse(response => decodeURIComponent(response.url()).includes(`/site-reviews/v1/${path}`) && method === (response.request().headers()['x-http-method-override'] || response.request().method()).toUpperCase());
const TITLE = 'Browser suite import probe';

try {
    // the console
    await page.goto(`${TOOLS}&tab=console`);
    await Promise.all([rest('GET', 'plugin/console'), page.click('#glsr-fetch-console')]);
    assert((await page.inputValue('#glsr-log-file')).length > 0, 'Reload fills the console textarea');
    const level = page.locator('select[name$="[level]"]');
    const levelBefore = await level.inputValue();
    await level.selectOption('1' === levelBefore ? '2' : '1');
    await Promise.all([rest('PUT', 'plugin/console/level'), page.click('#glsr-console-level')]);
    assert(await page.locator('#glsr-notices .notice, .glsr-notice').count() > 0, 'changing the level shows a notice');
    await level.selectOption(levelBefore);
    await Promise.all([rest('PUT', 'plugin/console/level'), page.click('#glsr-console-level')]);
    await Promise.all([rest('DELETE', 'plugin/console'), page.click('#glsr-clear-console')]);
    assert((await page.inputValue('#glsr-log-file')).includes('Console is empty'), 'Clear empties the console');

    // System Info
    await tab('system-info').click();
    const info_ = page.locator('#system-info textarea');
    await page.waitForFunction(() => {
        const el = document.querySelector('#system-info textarea');
        return el && !el.value.startsWith('Loading');
    });
    assert((await info_.inputValue()).includes('WordPress'), 'the System Info tab loads the report into its textarea');
    assert(await page.locator('#glsr-download-system-info').isEnabled(), 'and enables its download button');

    await page.reload();
    await page.waitForFunction(() => document.querySelector('#system-info textarea')?.value.includes('[PLUGIN]'), null, { timeout: 10000 });
    assert((await info_.inputValue()).includes('WordPress'), 'and loads it again when the page is reloaded on the tab');

    // a tool button, a card accordion and an expand link
    await tab('general').click();
    const card = page.locator('#tools-reset-assigned-meta').locator('xpath=ancestor::div[contains(@class,"glsr-card ")][1]');
    const wasClosed = await card.evaluate(el => el.classList.contains('closed'));
    await card.locator('.glsr-card__heading').click();
    assert(wasClosed !== await card.evaluate(el => el.classList.contains('closed')), 'clicking a card heading toggles it');
    if (await card.evaluate(el => el.classList.contains('closed'))) {
        await card.locator('.glsr-card__heading').click();
    }
    await Promise.all([rest('POST', 'reviews/counts'), card.locator('button[data-ajax-click]').click()]);
    await page.locator('#glsr-notices .notice').first().waitFor();
    assert(await page.locator('#glsr-notices .notice-success').count() > 0, 'running a tool shows its success notice');
    const expand = page.locator('a[data-expand]').first();
    if (await expand.count()) {
        const holder = expand.locator('xpath=ancestor::div[contains(@class,"glsr-card ")][1]');
        if (await holder.evaluate(el => el.classList.contains('closed'))) {
            await holder.locator('.glsr-card__heading').click(); // the link sits inside a closed card
        }
        const targetId = await expand.getAttribute('data-expand');
        const target = page.locator(targetId).locator('xpath=ancestor::div[contains(@class,"glsr-card ")][1]');
        await target.evaluate(el => el.classList.add('closed'));
        await expand.click();
        await page.waitForFunction(id => !document.querySelector(id)?.closest('.glsr-card')?.classList.contains('closed'), targetId);
        assert(true, 'an expand link opens the card it points at');
    } else {
        info('no expand link on the General tab');
    }

    // the CSV import
    const dir = mkdtempSync(path.join(os.tmpdir(), 'glsr-import-'));
    const csv = path.join(dir, 'reviews.csv');
    writeFileSync(csv, [
        'date,rating,title,content,name,email',
        `2026-01-02 10:00:00,5,${TITLE} one,The first imported probe review.,Probe One,probe-one@example.org`,
        `2026-01-03 10:00:00,4,${TITLE} two,The second imported probe review.,Probe Two,probe-two@example.org`,
        `the third of May,4,${TITLE} three,A row with a date the import cannot read.,Probe Three,probe-three@example.org`,
    ].join('\n'));
    const importCard = page.locator('#csv_import_file').locator('xpath=ancestor::div[contains(@class,"glsr-card ")][1]');
    if (await importCard.evaluate(el => el.classList.contains('closed'))) {
        await importCard.locator('.glsr-card__heading').click();
    }
    await page.setInputFiles('#csv_import_file', csv);
    await page.selectOption('#csv_date_format', 'Y-m-d H:i:s');
    equal(await importCard.locator('#csv_encoding option').count(), 16, 'File Encoding lists Detect automatically, Unicode and the 14 encodings');
    equal(await importCard.locator('#csv_encoding option').nth(1).innerText(), 'Unicode (UTF-8)', 'Unicode follows Detect automatically');
    equal(await importCard.locator('#csv_encoding option').nth(2).innerText(), 'Arabic (Windows-1256)', 'and the encodings are sorted by language');
    const importButton = importCard.locator('button[data-ajax-import]');
    assert(await importButton.isEnabled(), 'choosing a file enables the Import button');
    // core's import has an attachment stage only with an addon: stage 2 says one waits and stage 3 answers as an addon does
    const stageOf = request => (request.postData() || '').match(/name="stage"\r\n\r\n(\d)/)?.[1];
    let attachmentStatus = '';
    await page.route(url => decodeURIComponent(url.href).includes('/site-reviews/v1/reviews/import'), async route => {
        const stage = stageOf(route.request());
        if ('2' === stage) {
            const response = await route.fetch();
            return route.fulfill({ json: { ...await response.json(), attachments: 1 }, response });
        }
        if ('3' === stage) {
            return route.fulfill({ json: { imported: 1, message: 'Imported %d images', skipped: 0 } });
        }
        if ('4' === stage) {
            attachmentStatus = await page.locator('.glsr-progress__status').innerText();
        }
        return route.continue();
    });
    await importButton.click();
    await page.locator('.glsr-progress').waitFor();
    assert(true, 'the import shows its progress bar');
    await page.waitForFunction(title => [...document.querySelectorAll('#glsr-notices .notice')].some(el => /imported/i.test(el.textContent)), TITLE, { timeout: 60000 });
    assert(true, 'and ends with a notice that reviews were imported');
    await page.unrouteAll();
    equal(attachmentStatus, 'Imported 1 images', 'the progress bar fills in the count of an addon\'s attachment message');
    assert((await page.locator('#glsr-notices .bulk-action-errors').textContent()).includes('Incorrect date format'), 'the notice\'s details name the warning of the row it skipped');
    equal(wpCli(['post', 'list', '--post_type=site-review', '--post_status=any', `--s=${TITLE}`, '--format=count']), '2', 'the two rows are reviews now');
    const [download] = await Promise.all([page.waitForEvent('download'), page.locator('#glsr-notices [data-import-rows]').click()]);
    const file = readFileSync(await download.path());
    equal(download.suggestedFilename(), 'reviews-to-fix.csv', 'the notice\'s link downloads a file of the rows to fix');
    equal([...file.subarray(0, 3)].join(), '239,187,191', 'which starts with a UTF-8 BOM');
    const lines = file.subarray(3).toString().trim().split('\n');
    equal(lines.length, 2, 'and holds the header and the row it skipped');
    assert(lines[0].startsWith('date,rating,title') && lines[1].includes(`${TITLE} three`), 'as the file wrote them');

    // a cancelled import; every stage is answered here, so nothing reaches the site
    await page.route(url => decodeURIComponent(url.href).includes('/site-reviews/v1/reviews/import'), async route => {
        const stage = stageOf(route.request());
        if ('1' === stage) {
            return route.fulfill({ json: { errors: [], skipped: 0, total: 200 } });
        }
        if ('2' === stage) {
            return; // never answered: the page gives the request up on Cancel
        }
        await statusRead; // the last stage removes the progress bar
        return route.fulfill({ json: { notices: '' } });
    });
    let readStatus;
    const statusRead = new Promise(resolve => (readStatus = resolve));
    await page.setInputFiles('#csv_import_file', csv);
    await importButton.click();
    const barWidth = () => importButton.evaluate(el => [el.querySelector('.glsr-progress__bar').style.width, `${el.offsetWidth}px`]);
    await page.locator('.glsr-progress').waitFor();
    const [widthBefore] = await barWidth();
    await page.setViewportSize({ height: 900, width: 600 });
    await page.waitForFunction(before => `${document.querySelector('button.glsr-progress').offsetWidth}px` !== before, widthBefore);
    await page.waitForTimeout(500); // WordPress says the window was resized 200ms after the last resize
    const [bar, button] = await barWidth();
    equal(bar, button, 'the progress bar follows its button when the window is resized');
    await page.setViewportSize({ height: 900, width: 1280 });
    await importCard.locator('button[data-ajax-cancel]').click();
    await page.waitForTimeout(300); // the requests the page gave up have answered by now
    equal(await page.locator('.glsr-progress__status').innerText(), 'Cancelling, please wait...', 'Cancel leaves its message in the progress bar');
    readStatus();
    await page.locator('.glsr-progress').waitFor({ state: 'detached' });
    await page.unrouteAll({ behavior: 'ignoreErrors' });

    // an upload the web server refuses, on the route and on its admin-ajax fallback
    const refuse = route => route.fulfill({ body: '<html><body>413 Request Entity Too Large</body></html>', contentType: 'text/html', status: 413 });
    await page.route(url => decodeURIComponent(url.href).includes('/site-reviews/v1/reviews/import'), refuse);
    await page.route(url => url.pathname.endsWith('/admin-ajax.php'), refuse);
    await page.setInputFiles('#csv_import_file', csv);
    await importButton.click();
    const refused = await page.locator('#glsr-notices .notice-error').first().innerText({ timeout: 5000 }).catch(() => '');
    assert(refused.includes('restricts file uploads'), 'an upload the server refuses shows the upload size message');
    await page.unrouteAll({ behavior: 'ignoreErrors' });

    // Export Reviews posts its form: no review is newer than the date, and the page comes back with the message
    const exportCard = page.locator('#tools-export-reviews').locator('xpath=ancestor::div[contains(@class,"glsr-card ")][1]');
    if (await exportCard.evaluate(el => el.classList.contains('closed'))) {
        await exportCard.locator('.glsr-card__heading').click();
    }
    await exportCard.locator('input[type="date"]').fill('2099-01-01');
    await Promise.all([page.waitForNavigation(), exportCard.locator('button[type="submit"]').click()]);
    const exported = (await page.locator('#glsr-notices .notice').allInnerTexts()).join(' ');
    assert(exported.includes('No reviews were found to export'), 'Export Reviews shows its message when it finds no reviews');

    // Import Settings posts its form: a file that is not JSON changes no setting, and the page comes back
    const settingsCard = page.locator('#tools-import-plugin-settings').locator('xpath=ancestor::div[contains(@class,"glsr-card ")][1]');
    if (await settingsCard.evaluate(el => el.classList.contains('closed'))) {
        await settingsCard.locator('.glsr-card__heading').click();
    }
    const notJson = path.join(dir, 'settings.json');
    writeFileSync(notJson, 'not json');
    await page.setInputFiles('#settings_import_file', notJson);
    await Promise.all([page.waitForNavigation(), settingsCard.locator('button[type="submit"]').click()]);
    await page.waitForTimeout(200); // the card opens 10ms after the page starts
    assert(await settingsCard.evaluate(el => !el.classList.contains('closed')), 'the Import Settings card is open again after its form reloads the page');

    // the rollback dialog
    const rollback = page.locator('#rollback-plugin');
    if (await rollback.locator('#rollback_version option').count() > 1) {
        await rollback.locator('button[type="submit"]').click();
        const dialog = page.locator('#rollback-dialog');
        await dialog.waitFor({ state: 'visible' });
        assert(await dialog.locator('[data-cancel]').evaluate(el => el === document.activeElement), 'the rollback dialog opens with Cancel focused');
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        assert(true, 'Escape closes it without rolling back');
    } else {
        info('no rollback versions listed on this site');
    }

    equal(errors, [], 'the page logged no script error');
} finally {
    for (const id of wpCli(['post', 'list', '--post_type=site-review', '--post_status=any', `--s=${TITLE}`, '--field=ID']).split(/\s+/).filter(Boolean)) {
        wpCli(['post', 'delete', id, '--force']);
    }
    await browser.close();
}
done(`The Tools page behaves in ${ENGINE}`);
