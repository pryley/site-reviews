/**
 * A setting with a description for some of its values (its p[data-value] elements) shows the
 * description of the value that its select or input holds.
 */
export default class ValueDescription {
    static init (root = document) {
        root.querySelectorAll('.glsr-setting-field').forEach(field => {
            const control = field.querySelector('select, input:not([type="hidden"]), textarea');
            const descriptions = [...field.querySelectorAll('.description[data-value]')];
            if (control && descriptions.length) {
                new ValueDescription(control, descriptions)
            }
        })
    }

    constructor (control, descriptions) {
        this.control = control;
        this.descriptions = descriptions;
        ['change', 'input'].forEach(type => control.addEventListener(type, () => this.show()))
        this.show()
    }

    show () {
        this.descriptions.forEach(el => el.classList.toggle('hidden', el.dataset.value !== this.control.value))
    }
}
