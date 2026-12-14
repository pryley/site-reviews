/**
 * GLSR.load(token) and the GLSR.Request shim that a code snippet calls before a module has loaded.
 */
import { load } from '@/public/core/index.js';

/**
 * Resolve once the module is on the page.
 */
export default load

/**
 * Build the GLSR.Request a page has before the request module loads.
 */
export const requestShim = () => Object.fromEntries(
    ['log', 'pagedReviews', 'review', 'send', 'submit'].map(name => [
        name,
        (...args) => load('request').then(() => window.GLSR.Request[name](...args)),
    ])
);
