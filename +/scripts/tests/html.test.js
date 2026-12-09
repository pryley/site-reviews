const assert = require('node:assert/strict');
const { readFileSync, readdirSync } = require('node:fs');
const { join, relative } = require('node:path');
const { test } = require('node:test');

const ROOT = join(__dirname, '../..');

// each way a script reads a string as HTML
const HTML = [
    /\b(?:createContextualFragment|dangerouslySetInnerHTML|DOMParser|innerHTML|insertAdjacentHTML|outerHTML|parseHTMLUnsafe|RawHTML|setHTMLUnsafe|srcdoc|srcDoc)\b/,
    /\bdocument\.write/,
    /\.(?:html|parseHTML)\(/,
    /\bmodal\.(?:content|footer|header)\((?!\))/,
    /(?:\$|\bjQuery|\.(?:after|append|before|prepend|replaceWith))\(\s*["'`]\s*</,
];

// where the HTML of each file comes from
const FILES = {
    'blocks/surecart_product_rating/edit.jsx': 'the rendered block, through safeHTML()',
    'blocks/surecart_product_rating/view.js': 'the rendered summary',
    'integrations/divi/src/shared/edit.tsx': 'the rendered shortcode',
    'integrations/elementor/elementor-editor.js': 'the spinner',
    'scripts/admin/plugins/deactivate.js': 'the icons of the plugin',
    'scripts/admin/reviews/status.js': 'the title link and the counts of the list table',
    'scripts/admin/settings/premium-license.js': 'the rendered License Key row',
    'scripts/admin/shared/notice.js': 'the rendered notices, and the messages of a WP_Error',
    'scripts/public/core/helpers.js': 'parsed for its text',
    'scripts/public/modules/form/form.js': 'the rendered reviews and summary, and the form message',
    'scripts/public/modules/modal/modal.js': 'the content a caller passes',
    'scripts/public/modules/reviews/pagination.js': 'the rendered reviews and pagination',
    'scripts/public/modules/reviews/review.js': 'emptied',
    'scripts/public/modules/reviews/summary.js': 'the rendered summary',
};

const sources = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
    const path = join(dir, entry.name);
    if (entry.isDirectory()) {
        return ['node_modules', 'tests'].includes(entry.name) ? [] : sources(path);
    }
    return /\.(?:js|jsx|mjs|ts|tsx)$/.test(entry.name) ? [path] : [];
});

const found = () => ['blocks', 'integrations', 'packages', 'scripts']
    .flatMap(dir => sources(join(ROOT, dir)))
    .filter(path => HTML.some(pattern => pattern.test(readFileSync(path, 'utf8'))))
    .map(path => relative(ROOT, path));

test('a script reads a string as HTML only in the files listed above', () => {
    assert.deepEqual(found().sort(), Object.keys(FILES).sort())
});
