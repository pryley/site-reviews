/**
 * The tag select and the reset button of a text or textarea setting.
 * A textarea setting that is saved as one line refuses line breaks.
 */
export default class TextControls {
    static field (control) {
        return control.closest('.glsr-text-control')?.querySelector('input, textarea');
    }

    static init (root = document) {
        root.querySelectorAll('.glsr-text-control select').forEach(select => select.addEventListener('change', TextControls.onChange))
        root.querySelectorAll('.glsr-text-control button.glsr-text-control__reset').forEach(button => button.addEventListener('click', TextControls.onClick))
        root.querySelectorAll('.glsr-text-control--single-line textarea').forEach(textarea => {
            textarea.addEventListener('beforeinput', TextControls.onBeforeInput)
            textarea.addEventListener('keydown', TextControls.onKeydown)
        })
    }

    /**
     * Join the lines of text pasted or dropped into a one-line textarea.
     */
    static onBeforeInput (ev) {
        const textarea = ev.currentTarget;
        const text = ev.data ?? ev.dataTransfer?.getData('text/plain') ?? '';
        if (['insertLineBreak', 'insertParagraph'].includes(ev.inputType)) {
            ev.preventDefault()
        } else if (/[\r\n]/.test(text)) {
            ev.preventDefault()
            TextControls.write(textarea, text.replace(/\s*[\r\n]+\s*/g, ' '), textarea.selectionStart, textarea.selectionEnd)
        }
    }

    static onChange (ev) {
        const select = ev.currentTarget;
        const tag = select.value;
        const field = TextControls.field(select);
        select.value = ''; // show "Insert a tag" again
        if (tag && field) {
            const { scrollTop, selectionEnd, selectionStart } = field;
            TextControls.write(field, `{${tag}}`, selectionStart, selectionEnd)
            field.scrollTop = scrollTop;
        }
    }

    static onClick (ev) {
        const button = ev.currentTarget;
        const field = TextControls.field(button);
        if (field && field.value !== button.dataset.default) {
            TextControls.write(field, button.dataset.default)
        }
    }

    /**
     * Submit the form with Enter as a text input does.
     */
    static onKeydown (ev) {
        if ('Enter' !== ev.key || ev.isComposing) {
            return;
        }
        ev.preventDefault()
        const form = ev.currentTarget.form;
        const button = [...(form?.elements ?? [])].find(el => 'submit' === el.type); // the form's default button
        if (button) {
            button.click()
        } else {
            form?.requestSubmit()
        }
    }

    /**
     * Replace the text between two positions of the field and leave the focus in it.
     */
    static write (field, text, start = 0, end = field.value.length) {
        field.focus() // execCommand writes to the focused field
        field.setSelectionRange(start, end)
        if (!document.execCommand('insertText', false, text)) {
            field.setRangeText(text, start, end, 'end') // without undo
        }
    }
}
