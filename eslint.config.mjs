/**
 * The rules of the JS standard that ESLint can check in +/scripts.
 *
 *     npm run lint:js
 */

/**
 * The files that call a WordPress API built on jQuery.
 */
export const JQUERY_FILES = [
    '+/scripts/admin/reviews/quick-edit.js', // the keydown handler of inlineEditPost
    '+/scripts/admin/settings/color-picker.js', // wpColorPicker
    '+/scripts/admin/settings/strings.js', // sortable
    '+/scripts/admin/shared/notice.js', // the wp-updates-notice-added event
    '+/scripts/admin/shared/screen-meta.js', // screenMeta
    '+/scripts/admin/tools/progress-bar.js', // the wp-window-resized event
];

const JQUERY_MESSAGE = 'Use the DOM. jQuery is for the WordPress APIs built on it, in the files eslint.config.mjs lists.';
const PROTOTYPE_MESSAGE = 'Write an ES class.';

export default [
    {
        ignores: ['+/scripts/admin/vendor/**'],
    },
    {
        files: ['+/scripts/**/*.{js,mjs}'],
        rules: {
            'no-restricted-globals': ['error',
                { message: JQUERY_MESSAGE, name: '$' },
                { message: JQUERY_MESSAGE, name: 'jQuery' },
            ],
            'no-restricted-syntax': ['error',
                { // Foo.prototype = {}
                    message: PROTOTYPE_MESSAGE,
                    selector: 'AssignmentExpression[left.type="MemberExpression"][left.property.name="prototype"]',
                },
                { // Foo.prototype.bar = function () {}
                    message: PROTOTYPE_MESSAGE,
                    selector: 'AssignmentExpression[left.object.type="MemberExpression"][left.object.property.name="prototype"]',
                },
            ],
            'no-var': 'error',
        },
    },
    {
        files: JQUERY_FILES,
        rules: {
            'no-restricted-globals': 'off',
        },
    },
];
