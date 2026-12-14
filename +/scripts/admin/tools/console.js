/**
 * The log textarea of the Console tab and its Reload and Clear buttons.
 */
export default class Console {
    static init (root = document) {
        const textarea = root.querySelector('#glsr-log-file');
        if (!textarea) return;
        root.querySelectorAll('[data-console]').forEach(button => button.addEventListener('site-reviews/tool', ({ detail }) => {
            if (detail.success && 'console' in detail.data) {
                textarea.value = detail.data.console;
            }
        }))
    }
}
