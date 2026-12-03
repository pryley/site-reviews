const labels = new WeakMap(); // a busy button's own nodes, by button

export default (el) => {
    const loaded = () => {
        if ('true' === el.getAttribute('aria-busy')) {
            el.replaceChildren(...(labels.get(el) || []));
            labels.delete(el);
            el.setAttribute('aria-busy', false);
            el.removeAttribute('disabled');
        }
    }
    const loading = () => {
        if ('false' === el.getAttribute('aria-busy')) {
            el.setAttribute('aria-busy', true);
            el.setAttribute('disabled', '');
            labels.set(el, [...el.childNodes]);
            const spinner = document.createElement('span');
            spinner.className = 'glsr-loading';
            el.replaceChildren(spinner, el.dataset.loading || el.textContent); // a string becomes a text node, never markup
        }
    }
    return { el, loading, loaded };
}
