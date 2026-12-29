import BusyButton from '@/admin/shared/busy-button.js';
import Notice, { nodes } from '@/admin/shared/notice.js';
import Request from '@/public/modules/request/request.js';

/**
 * The Send a test email button of a template setting and its dialog, which posts the template
 * as it is in the editor to plugin/emails/{email}/test.
 */
export default class TestEmail {
    static init (root = document) {
        const template = root.querySelector('#glsr-test-email-dialog');
        if (!template) return;
        root.querySelectorAll('button.glsr-textarea-editor__test').forEach(button => new TestEmail(button, template))
    }

    constructor (button, template) {
        this.button = button;
        this.dialog = null;
        this.pressed = null;
        this.template = template;
        button.addEventListener('click', this.open.bind(this))
    }

    close () {
        if (!this.dialog || this.isSending()) return;
        document.body.classList.remove('modal-open')
        this.dialog.close()
        this.dialog.remove()
        this.dialog = null;
        this.button.focus()
    }

    fail (message) {
        const notice = document.createElement('div');
        const content = document.createElement('div');
        notice.className = 'components-notice is-error';
        content.className = 'components-notice__content';
        content.append(...nodes(message))
        notice.append(content)
        this.dialog.querySelector('.glsr-test-email__notice').replaceChildren(notice)
    }

    isSending () {
        return 'true' === this.dialog.querySelector('button[type="submit"]').getAttribute('aria-busy');
    }

    onClick (ev) {
        // ignore a selection dragged out of the field
        const backdrop = ev.target === this.dialog && this.pressed === this.dialog;
        if (backdrop || ev.target.closest('button[type="button"]')) {
            this.close()
        }
    }

    async onSubmit (ev) {
        ev.preventDefault()
        const input = this.dialog.querySelector('input[type="email"]');
        if (!input.checkValidity()) return;
        const state = BusyButton(this.dialog.querySelector('button[type="submit"]'));
        state.loading()
        const { data, success } = await Request.send({
            body: {
                message: this.button.closest('.glsr-textarea-editor').querySelector('textarea').value,
                to: input.value.trim(),
            },
            method: 'POST',
            path: `plugin/emails/${this.button.dataset.email}/test`,
        });
        state.loaded()
        if (!success) {
            this.fail(data?.message)
            return;
        }
        this.close()
        Notice.add('success', data.message)
    }

    open () {
        this.dialog = this.template.content.firstElementChild.cloneNode(true);
        const input = this.dialog.querySelector('input[type="email"]');
        const submit = this.dialog.querySelector('button[type="submit"]');
        const from = document.querySelector('input[name$="[notification_from]"]')?.value.trim();
        if (from) {
            input.value = from;
        }
        if (!input.checkValidity()) {
            input.value = input.defaultValue; // a tag such as {admin_email}
        }
        submit.disabled = !input.checkValidity();
        input.addEventListener('input', () => (submit.disabled = !input.checkValidity()))
        this.dialog.addEventListener('cancel', ev => { // the Escape key
            ev.preventDefault()
            this.close()
        })
        this.dialog.addEventListener('click', this.onClick.bind(this))
        this.dialog.addEventListener('pointerdown', ev => (this.pressed = ev.target))
        this.dialog.querySelector('form').addEventListener('submit', this.onSubmit.bind(this))
        document.body.append(this.dialog)
        document.body.classList.add('modal-open')
        this.dialog.showModal()
        input.select()
    }
}
