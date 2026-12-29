/** global: GLSR, Image */

/**
 * The Details metabox of the review editor.
 */
export default class Metabox {
    static init (root = document) {
        root.querySelectorAll('.glsr-metabox__field input[data-edit-review]').forEach(input => input.addEventListener('change', Metabox.onToggle))
        root.querySelectorAll('.glsr-metabox__field[data-field="avatar"] input').forEach(input => input.addEventListener('change', Metabox.onChangeImage))
        root.querySelectorAll('.glsr-metabox__field[data-field="type"] select').forEach(select => select.addEventListener('change', Metabox.onChangeType))
    }

    static onChangeImage (ev) {
        const input = ev.currentTarget;
        Metabox.switchImage(input.parentElement.querySelector('img'), input.value)
    }

    static onChangeType (ev) {
        document.querySelectorAll('.glsr-metabox__field[data-field="url"]').forEach(field => {
            field.style.display = 'local' === ev.target.value ? 'none' : '';
        })
    }

    // put the values back when Edit Details is unticked
    static onToggle (ev) {
        const editing = ev.currentTarget.checked;
        ev.currentTarget.parentElement.classList.toggle('is-checked', editing) // WordPress styles the switch by this class
        document.querySelectorAll('.glsr-metabox__value').forEach(field => {
            if (editing) {
                field.dataset.value = field.value;
            } else {
                field.value = field.dataset.value ?? field.value;
                if ('url' === field.type) {
                    Metabox.switchImage(field.parentElement.querySelector('img'), field.value)
                }
            }
            field.disabled = !editing;
        })
        GLSR.Rating.rebuild()
    }

    static switchImage (img, src) {
        if (!img) return;
        const image = new Image();
        image.onerror = () => (img.src = img.dataset.fallback);
        image.onload = () => (img.src = image.src);
        image.src = src;
    }
}
