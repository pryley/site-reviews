/**
 * The tag select and the reset button of a textarea setting.
 */
export default class TextControls {
    static init (root = document) {
        root.querySelectorAll('.glsr-text-control select').forEach(select => select.addEventListener('change', TextControls.onChange))
        root.querySelectorAll('.glsr-text-control button.glsr-text-control__reset').forEach(button => button.addEventListener('click', TextControls.onClick))
    }

    static onChange (ev) {
        const select = ev.currentTarget;
        const tag = select.value;
        const textarea = TextControls.textarea(select);
        select.value = ''; // show "Insert a tag" again
        if (tag && textarea) {
            const { scrollTop, selectionEnd, selectionStart } = textarea;
            TextControls.write(textarea, `{${tag}}`, selectionStart, selectionEnd)
            textarea.scrollTop = scrollTop;
        }
    }

    static onClick (ev) {
        const button = ev.currentTarget;
        const textarea = TextControls.textarea(button);
        if (textarea && textarea.value !== button.dataset.default) {
            TextControls.write(textarea, button.dataset.default)
        }
    }

    static textarea (control) {
        return control.closest('.glsr-text-control')?.querySelector('textarea');
    }

    /**
     * Replace the text between two positions of the textarea and leave the focus in it.
     */
    static write (textarea, text, start = 0, end = textarea.value.length) {
        textarea.focus() // execCommand writes to the focused field
        textarea.setSelectionRange(start, end)
        if (!document.execCommand('insertText', false, text)) {
            textarea.setRangeText(text, start, end, 'end') // without undo
        }
    }
}
