/**
 * The ESLint rules of eslint.config.mjs, run on snippets as if they were files in +/scripts.
 */
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, resolve } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { JQUERY_FILES } from '../../../eslint.config.mjs';

const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../../..');

// the ESLint that `wp-scripts lint-js` runs
const { ESLint } = createRequire(import.meta.resolve('@wordpress/scripts/package.json'))('eslint');
const eslint = new ESLint({ cwd: ROOT });

const rules = async (code, file) => {
    const [result] = await eslint.lintText(code, { filePath: resolve(ROOT, file) });
    return result.messages.map((message) => message.ruleId);
};

test('jQuery and $ are reported outside the files that call a WordPress jQuery API', async () => {
    assert.deepEqual(await rules("jQuery('.glsr-filter').hide();\n", '+/scripts/admin/reviews/filter.js'), ['no-restricted-globals']);
    assert.deepEqual(await rules("$('.glsr-filter').hide();\n", '+/scripts/admin/reviews/filter.js'), ['no-restricted-globals']);
    assert.deepEqual(await rules("if ('function' === typeof jQuery) {}\n", '+/scripts/public/core/dom.js'), ['no-restricted-globals']);
    assert.deepEqual(await rules("const $ = (selector) => document.querySelector(selector);\n$('.glsr');\n", '+/scripts/admin/reviews/filter.js'), []);
});

test('jQuery is allowed in each file that calls a WordPress jQuery API', async () => {
    for (const file of JQUERY_FILES) {
        assert.ok(existsSync(resolve(ROOT, file)), `${file} is listed and does not exist`);
        assert.match(readFileSync(resolve(ROOT, file), 'utf8'), /\bjQuery\(/, `${file} is listed and does not call jQuery`);
        assert.deepEqual(await rules("jQuery(document).trigger('wp-updates-notice-added');\n", file), []);
    }
});

test('an assignment to a prototype is reported', async () => {
    assert.deepEqual(await rules('function Tabs () {}\nTabs.prototype = { init () {} };\n', '+/scripts/admin/shared/tabs.js'), ['no-restricted-syntax']);
    assert.deepEqual(await rules('function Tabs () {}\nTabs.prototype.init = function () {};\n', '+/scripts/admin/shared/tabs.js'), ['no-restricted-syntax']);
    assert.deepEqual(await rules('class Tabs { init () {} }\nnew Tabs();\n', '+/scripts/admin/shared/tabs.js'), []);
});

test('var is reported', async () => {
    assert.deepEqual(await rules('var count = 0;\n', '+/scripts/public/core/dom.js'), ['no-var']);
    assert.deepEqual(await rules('let count = 0;\ncount++;\n', '+/scripts/public/core/dom.js'), []);
});

test('the copied vendor scripts are not linted', async () => {
    assert.equal(await eslint.isPathIgnored(resolve(ROOT, '+/scripts/admin/vendor/microlighter/highlight.js')), true);
});
