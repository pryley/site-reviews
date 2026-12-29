import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { checkNames, checkRepository } from '../../packages/build/css-names.mjs';

const root = fileURLToPath(new URL('../../../', import.meta.url));

// the classes WordPress and other plugins print, and Action Scheduler's column and status names
const FOREIGN = [
    /^(?:about|action|column|components|dashicons|inline-edit|locked-indicator|misc-pub|notice|ui-sortable|wp)(?:-|$|__)/,
    /^(?:admin-color|bulk-edit|post-type|site-review_page|taxonomy)-?/,
    /^language-(?:bash|css|html|js|php|shortcode)$/,
    /^glsr-icon-svg__/, // icon.svg
    'approve', 'button', 'button-link', 'check-column', 'closed', 'code', 'count-0', 'dashicon', 'description',
    'edit-php', 'folded', 'fs-notice', 'gl-active', 'gl-selected', 'hidden', 'hide-column-tog', 'id', 'inline',
    'inside', 'metabox-holder', 'mobile', 'nav-tab-active', 'no-js', 'notification-dialog', 'page-title-action',
    'postbox', 'respond', 'row-actions', 'screen-reader-text', 'settings-error', 'small-text', 'sorting-indicator',
    'spam', 'spinner', 'star', 'star-rating', 'status-pending', 'submit', 'subsubsub', 'tablenav', 'trash',
    'unapprove', 'update-message', 'visible', 'widget-title', 'wrap',
];

// the partials that hold a component of another name
const PARTIALS = {
    'addon': 'addons',
    'addons': 'addons',
    'columns': 'welcome',
    'dashboard': 'dashboard-widget',
    'error-message': 'notices',
    'heading': 'card',
    'help': 'tooltip',
    'hidden': 'base',
    'icon-svg': 'flyout',
    'impact': 'card',
    'inline-edit': 'list-table',
    'input': 'metabox',
    'label': 'metabox',
    'no-margins': 'base',
    'notice': 'notices',
    'notice-catcher': 'notices',
    'premium': 'addons',
    'progress': 'progress-bar',
    'publish-action': 'editor',
    'response': 'editor',
    'responsive-table': 'list-table',
    'screenshot': 'welcome',
    'spinner': 'base',
    'star-rating': 'metabox',
    'subsubsub': 'tabs',
    'table': 'list-table',
    'tag': 'base',
    'youtube': 'videos',
};

const check = (css, print = '') => checkNames({ foreign: ['button'], sources: [print], stylesheets: [{ css, file: 'a.css' }] });

test('the admin stylesheets follow the naming rules', () => {
    const options = {
        built: [
            'glsr-field-choice', // MetaboxField
            'glsr-star-rating--stars', // star-rating.js
            /^glsr-addons?(?:__|$)/, // the Features page of Site Reviews Premium
        ],
        foreign: FOREIGN,
        root,
        sources: [{ paths: ['+/packages', '+/scripts', 'config', 'plugin', 'views'], root }],
    };
    assert.deepEqual(checkRepository({ ...options, partials: PARTIALS, stylesheets: ['+/styles/admin'] }), []);
    assert.deepEqual(checkRepository({ ...options, stylesheets: ['+/packages/components', '+/styles/deactivate-plugin.css'] }), []);
});

test('a component, a part, a kind and a state pass', () => {
    assert.deepEqual(check('.glsr-card__title--logo.is-open > .button { &:hover, &::after { color: red } }', 'glsr-card__title--logo'), []);
});

test('a name without the prefix, a second level and an underscore fail', () => {
    for (const name of ['title', 'glsr-card__title__icon', 'glsr-card_title', 'glsri-media']) {
        assert.equal(check(`.${name} {}`, name).length, 1, name);
    }
});

test('a class that nothing prints fails', () => {
    assert.deepEqual(check('\n.glsr-card {}', 'glsr-cards'), ['a.css:2 "glsr-card" isn\'t printed']);
});

test('a class or part of a name after an ampersand fails', () => {
    for (const selector of ['&__title', '&--wide', '&.is-open', '&:not(:hover).is-open', '.is-open &']) {
        assert.match(check(`.glsr-card { ${selector} {} }`, 'glsr-card')[0], /in full/, selector);
    }
});

test('a state without its component fails', () => {
    assert.match(check('label.is-open {}')[0], /write the component/);
});

test('a comment, a string and an at-rule are skipped', () => {
    assert.deepEqual(check('/* .a {} */ @media (min-width: 1px) { .button { content: ".b {"; } } // .c {}'), []);
});

test('a component in the partial of another fails', () => {
    const partials = { table: 'list-table' };
    const move = (file, css) => checkNames({ foreign: ['notice'], partials, sources: ['glsr-card glsr-table'], stylesheets: [{ css, file }] });
    assert.deepEqual(move('styles/card.css', '.glsr-card .glsr-table, .glsr-card > .notice {}'), []);
    assert.deepEqual(move('styles/card.css', '.glsr-card {} .glsr-table td {} .notice .glsr-table {}'), ['styles/card.css:1 move ".notice .glsr-table" to list-table.css']);
});
