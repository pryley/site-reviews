/**
 * A review's text on the admin screens: the editor's Title input and content textarea show it as
 * the reviewer typed it, an unchanged save keeps the stored value, a response keeps its backslashes
 * and quotes, and quick edit holds the text.
 *
 * Needs wp-env running. Run: npm run test:browser -- review-text
 */
import { REVIEWS, adminUrl, createReview, deleteReview, launch, login, reporter, restRequest } from './harness.mjs';

const { assert, done, equal, info } = reporter();
const browser = await launch();
const context = await browser.newContext({ viewport: { height: 900, width: 1280 } });
const page = await context.newPage();
await login(page);
let reviewId = 0;
try {
    const typedTitle = 'Fish & Chips <3 & "quotes" > all';
    const typedContent = 'I <3 it & "quotes" <b>not bold</b> and 5 < 6';
    const review = await createReview(context, { content: typedContent, title: typedTitle });
    reviewId = review.id;
    const stored = await restRequest(context, 'GET', `${REVIEWS}/${reviewId}`);
    info(`stored title: ${stored.title}`);
    info(`stored content: ${stored.content}`);

    await page.goto(adminUrl(`post.php?post=${reviewId}&action=edit`));
    const titleShown = await page.inputValue('#title');
    equal(titleShown, typedTitle, 'the Title input shows the title as typed');
    const contentShown = await page.inputValue('#content');
    equal(contentShown, 'I <3 it & "quotes" not bold and 5 < 6', 'the content textarea shows the text as typed, without the tag');

    await Promise.all([page.waitForNavigation(), page.click('#publish')]);
    const saved = await restRequest(context, 'GET', `${REVIEWS}/${reviewId}`);
    equal(saved.title, stored.title, 'an unchanged save keeps the stored title');
    equal(saved.content, stored.content, 'an unchanged save keeps the stored content');

    const typedResponse = 'It\'s in C:\\docs\\help, "thanks"';
    await page.fill('#response', typedResponse);
    await Promise.all([page.waitForNavigation(), page.click('#publish')]);
    const responded = await restRequest(context, 'GET', `${REVIEWS}/${reviewId}`);
    equal(responded.response, typedResponse, 'a response keeps its backslashes and quotes');
    equal(await page.inputValue('#response'), typedResponse, 'the response textarea shows the response as typed');

    await page.goto(adminUrl('edit.php?post_type=site-review'));
    const inline = await page.textContent(`#inline_edit_${reviewId} ._post_content`);
    assert((inline || '').includes('I <3 it & "quotes" not bold and 5 < 6'), 'quick edit holds the content as typed');
    assert(!(inline || '').includes('&lt;'), 'quick edit holds no entity');
    const after = await restRequest(context, 'GET', `${REVIEWS}/${reviewId}`);
    info(`after the list page: id ${after.id ?? 'none'}`);
} finally {
    if (reviewId) await deleteReview(context, reviewId).catch(error => info(`delete: ${error.message.split('\n')[0]}`));
    await browser.close();
}
done('review text');
