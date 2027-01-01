/**
 * Load the built scripts of assets/scripts (run `make build:assets` first).
 */

const fs = require('fs');
const path = require('path');
const { JSDOM } = require('jsdom');

const ASSETS = path.resolve(__dirname, '../../../assets/scripts');

// EnqueueAdminAssets::config() with the keys that InlineScript::build() adds
const adminConfig = () => ({
    compat: true,
    debug: { enabled: false },
    nameprefix: 'site-reviews',
    rating: { max: 5, min: 0 },
    request: {
        ajax: { rest: 'glsr_rest_request', url: 'https://example.org/wp-admin/admin-ajax.php' },
        nonce: 'def456',
        routes: {
            console: { method: 'GET', path: 'plugin/console' },
            import: { method: 'POST', path: 'reviews/import' },
            rollback: { method: 'POST', path: 'plugin/rollback' },
            'system-info': { method: 'GET', path: 'plugin/system-info' },
            'table-engine': { method: 'PUT', path: 'plugin/tables/{table}/engine' },
        },
        url: 'https://example.org/wp-json/site-reviews/v1/',
    },
    text: {
        cancel: 'Cancel',
        cancelling: 'Cancelling, please wait...',
        importError: 'Your server restricts file uploads to less than 2 MB in size.',
        nothingFound: 'Nothing found.',
        rollbackError: 'Rollback failed',
        searching: 'Searching...',
        systemInfo500: 'Site Reviews was unable to fetch the System Info because WordPress crashed.',
        systemInfoError: 'Site Reviews was unable to fetch the System Info: %1$s %2$s',
        systemInfoFailed: 'Unable to fetch the System Info.',
    },
    urls: { addons: 'https://example.org/wp-admin/edit.php?post_type=site-review&page=glsr-addons' },
});

// EnqueuePublicAssets::config() with the keys that InlineScript::build() adds
const publicConfig = () => ({
    captcha: [],
    compat: true,
    debug: { enabled: false },
    modal: { wrappedBy: ['block'] },
    nameprefix: 'site-reviews',
    pagination: { fixed: ['#wpadminbar', '.site-navigation-fixed'], urlParameter: 'reviews-page' },
    rating: { clearable: false, max: 5, min: 0, tooltip: 'Select a Rating' },
    request: {
        ajax: { action: 'glsr_public_action', rest: 'glsr_rest_request', url: 'https://example.org/wp-admin/admin-ajax.php' },
        nonce: false,
        routes: { 'submit-review': 'submissions' },
        url: 'https://example.org/wp-json/site-reviews/v1/',
    },
    styles: Object.fromEntries(['variables', 'keyframes', 'base', 'loaders', 'pagination', 'star-rating', 'review', 'flags', 'summary', 'form', 'field-label', 'field-input', 'field-choice', 'field-toggle', 'field-range', 'field-rating', 'button', 'modal', 'debug'].map(c => [c, `https://example.org/wp-content/plugins/site-reviews/assets/styles/base/${c}.css?ver=9.0.0`])),
    text: { closeModal: 'Close Modal' },
    validation: {
        field: 'glsr-field',
        fieldError: 'glsr-field-is-invalid',
        fieldHidden: 'glsr-hidden',
        fieldMessage: 'glsr-field-error',
        fieldRequired: 'glsr-required',
        fieldValid: 'glsr-field-is-valid',
        form: 'glsr-form',
        formError: 'glsr-form-is-invalid',
        formMessage: 'glsr-form-message',
        formMessageFailed: 'glsr-form-failed',
        formMessageSuccess: 'glsr-form-success',
        inputError: 'glsr-is-invalid',
        inputValid: 'glsr-is-valid',
        strings: { errors: 'Please fix the submission errors.', required: 'This field is required.' },
    },
});

// InlineScript::build() with the keys that an 8.x localize filter added
const inlineScript = (config, added = {}) => {
    const values = { GLSR_CONFIG: config, GLSR_DEPRECATED: added, GLSR_VERSION: '9.0.0' };
    return read('inline-script.js').replace(/GLSR_(CONFIG|DEPRECATED|VERSION)/g, name => JSON.stringify(values[name]));
}

const read = (file) => fs.readFileSync(path.join(ASSETS, file), 'utf8');

// `before` runs between the inline script and the built script
const load = (file, inline, { after = [], before = '', html = '', url = 'https://example.org/' } = {}) => {
    const infos = [];
    const warnings = [];
    const { window } = new JSDOM(`<!doctype html><html><body>${html}</body></html>`, {
        runScripts: 'outside-only',
        url,
    });
    window.console.info = (...args) => infos.push(args.join(' '));
    window.console.warn = (...args) => warnings.push(args.join(' '));
    window.eval(inline)
    window.eval(before)
    window.eval(fs.readFileSync(path.join(ASSETS, file), 'utf8'))
    after.forEach(name => window.eval(read(name)))
    window.document.dispatchEvent(new window.Event('DOMContentLoaded')) // the admin script starts here
    return { infos, read, warnings, window };
};

const DEPENDENCIES = () => JQUERY;

// the modal needs dialog.showModal() which jsdom doesn't have
const DIALOG = 'HTMLDialogElement.prototype.showModal = function () {};';

// jsdom doesn't have the Popover API so a popover is open while it has data-open
const POPOVER = `
HTMLElement.prototype.showPopover = function () { this.dataset.open = ''; this.dispatchEvent(Object.assign(new Event('toggle'), { newState: 'open' })) };
HTMLElement.prototype.hidePopover = function () { delete this.dataset.open; this.dispatchEvent(Object.assign(new Event('toggle'), { newState: 'closed' })) };`;

const scripts = (name, modes) => ['compat', 'debug'].filter(mode => modes[mode]).map(mode => `${name}-${mode}.js`);

/**
 * @param {Object} options
 * @param {Object} options.added  The keys that an 8.x localize filter added
 * @param {string} options.before Code that runs before the built script
 * @param {boolean} options.compat Compat mode is on: the config says so and the compat script follows
 * @param {boolean} options.debug Debug mode is on: the config says so and the debug script follows
 * @param {Object} options.config Subjects that replace those of the default config
 * @param {string} options.inline The whole inline script, in place of the default
 */
const loadAdmin = ({ added, before = '', compat = true, config = {}, debug = false, html, inline, url } = {}) => load(
    'admin/admin.js',
    inline ?? inlineScript({ ...adminConfig(), ...config, compat, debug: { enabled: debug, ...config.debug } }, added),
    { after: scripts('admin/admin', { compat, debug }), before: DEPENDENCIES() + before, html, url }
);

// the notices bundle of a screen without the admin bundle
const loadNotices = ({ html } = {}) => load('admin/notices.js', `window.GLSR = window.GLSR || {}; window.GLSR.config = window.GLSR.config || ${JSON.stringify({ nameprefix: 'site-reviews', request: adminConfig().request })};`, { before: ANIMATE, html });

// the text controls of a screen without the admin bundle
const loadTextControls = ({ html } = {}) => load('admin/text-controls.js', '', { before: EXEC_COMMAND + POPOVER, html });

// the text controls write with setRangeText because jsdom doesn't have execCommand
const EXEC_COMMAND = 'document.execCommand = function () { return false; };';

// a fade finishes at once because jsdom doesn't have Web Animations
const ANIMATE = 'Element.prototype.animate = function () { var animation = { finished: Promise.resolve(), onfinish: null }; setTimeout(function () { animation.onfinish && animation.onfinish(); }, 0); return animation; };';

const loadPublic = ({ added, before = '', inline, compat = !inline, config = {}, debug = false, html, url } = {}) => load(
    'site-reviews.js',
    inline ?? inlineScript({ ...publicConfig(), ...config, compat, debug: { enabled: debug, ...config.debug } }, added),
    { after: scripts('site-reviews', { compat, debug }), before: DIALOG + before, html, url }
);

const JQUERY = fs.readFileSync(require.resolve('jquery/dist/jquery.js'), 'utf8');

// run the fn of jQuery(fn) at once with the real jQuery
const JQUERY_READY = JQUERY + ';window.jQuery = (fn) => fn(window.$);';

// wp.ajax.send() keeps each request in window.sent
const WP = 'window.sent = []; window.wp = { ajax: { send: (request) => { window.sent.push(request); return { always: () => {} }; } }, i18n: { __: (text) => text } };';

// jsdom does not give a form its fields as properties (form.version)
const FORM_FIELDS = 'document.querySelectorAll("form").forEach(form => [...form.elements].filter(el => el.name).forEach(el => Object.defineProperty(form, el.name, { get: () => form.elements.namedItem(el.name) })));';

const loadRollback = ({ before = '', html } = {}) => load(
    'rollback.js',
    inlineScript(adminConfig()),
    { before: JQUERY_READY + WP + FORM_FIELDS + before, html }
);

// the block editor has both scripts on one page
const loadBoth = ({ debug = false, html = '', order = ['public', 'admin'] } = {}) => {
    const infos = [];
    const warnings = [];
    const errors = [];
    const { window } = new JSDOM(`<!doctype html><html><body>${html}</body></html>`, {
        runScripts: 'outside-only',
        url: 'https://example.org/wp-admin/post.php',
    });
    window.console.error = (...args) => errors.push(args.join(' '));
    window.console.info = (...args) => infos.push(args.join(' '));
    window.console.warn = (...args) => warnings.push(args.join(' '));
    const inline = {
        admin: inlineScript({ ...adminConfig(), compat: true, debug: { enabled: debug } }),
        public: inlineScript({ ...publicConfig(), compat: true, debug: { enabled: debug } }),
    };
    const names = { admin: 'admin/admin', public: 'site-reviews' };
    window.eval(DEPENDENCIES() + DIALOG)
    // PHP prints the admin's inline script first
    window.eval(inline.admin)
    window.eval(inline.public)
    order.forEach(bundle => {
        window.eval(read(`${names[bundle]}.js`))
        scripts(names[bundle], { compat: true, debug }).forEach(file => window.eval(read(file)))
    })
    return { errors, infos, warnings, window };
};

module.exports = { DIALOG, POPOVER, adminConfig, inlineScript, loadAdmin, loadBoth, loadNotices, loadPublic, loadRollback, loadTextControls, publicConfig, read };
