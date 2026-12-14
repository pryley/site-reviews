/**
 * The stylesheets a root or partial names in data-glsr-styles.
 */
import config from './config.js';

export const SELECTOR = '[data-glsr-styles]';

// the stylesheets every component depends on
const SHARED = ['variables', 'keyframes', 'base', 'loaders'];

const id = (component) => `glsr-css-${component}`;

const has = (component) => null !== document.getElementById(id(component));

const link = (component, href) => {
    const el = document.createElement('link');
    el.id = id(component);
    el.rel = 'stylesheet';
    el.href = href;
    return el;
}

/**
 * Add a link for each component the page does not have.
 */
export const ensure = (components) => {
    const urls = config.styles || {};
    const wanted = has('shared') ? components : [...SHARED, ...components];
    wanted.forEach((component) => {
        if (!has(component) && urls[component]) {
            document.head.appendChild(link(component, urls[component]))
        }
    })
}

/**
 * Ensure the components named on an element and on the elements inside it.
 */
export const declared = (root) => {
    const elements = [...root.querySelectorAll(SELECTOR)];
    if (root.matches?.(SELECTOR)) {
        elements.unshift(root)
    }
    const components = elements.flatMap(el => (el.dataset.glsrStyles || '').split(/\s+/).filter(Boolean));
    if (components.length) {
        ensure([...new Set(components)])
    }
}
