/** global: GLSR */

/**
 * The event names of Site Reviews before 9.0.0: each kept name is triggered beside its replacement
 * and a script that triggers a removed name is reported.
 */

import { whenAttached } from '@/public/core/index.js';
import deprecated from '@/compat/deprecated.js';

// a name that 9.0.0 removed => what to call instead
const REMOVED = {
    'block:site-reviews/form': 'GLSR_init(root)',
    'block:site-reviews/review': 'GLSR_init(root)',
    'block:site-reviews/reviews': 'GLSR_init(root)',
    'block:site-reviews/summary': 'GLSR_init(root)',
    'site-reviews/forms/init': 'GLSR.Form.init(root)',
};

const element = (el) => 1 === el?.nodeType ? el : document;

export default ({ listen, report }) => {
    const { Event } = window.GLSR;

    let isRelaying = false; // if an old name is being relayed from here
    let running = null; // the command that is running
    let paginated = null; // the list whose page changed

    const relay = (name, ...args) => {
        if (name === running) return;
        const wasRelaying = isRelaying;
        isRelaying = true;
        try {
            Event.trigger(name, ...args)
        } finally {
            isRelaying = wasRelaying;
        }
    }

    // keep a command as running until its module has run it
    const command = (name, replacement, fn) => listen(name, (...args) => {
        if (isRelaying) return;
        deprecated(`Triggering ${name}`, replacement)
        running = name;
        const done = () => { running = null; };
        try {
            const result = fn(...args);
            if (result?.then) {
                result.then(done, done)
            } else {
                done()
            }
        } catch (error) {
            done()
            throw error;
        }
    })

    // wait for the reviews module to load
    const review = (fn) => window.GLSR.load('reviews').then(() => fn(window.GLSR.Review))

    listen('site-reviews/initialized', ({ root }) => {
        if (root === document) {
            relay('site-reviews/loaded')
        }
    })
    listen('site-reviews/review/paginated', ({ response, review }) => {
        paginated = review;
        relay('site-reviews/pagination/handle', response, review.pagination)
    })
    listen('site-reviews/review/initialized', ({ instances, root }) => {
        const isPageChange = paginated && paginated === instances[0];
        paginated = null;
        relay('site-reviews/excerpts/init', root === document ? undefined : root)
        relay('site-reviews/modal/init')
        if (!isPageChange) {
            relay('site-reviews/pagination/init')
        }
    })
    listen('site-reviews/form/submitted', ({ form, response }) => relay('site-reviews/form/handle', response, form.el))
    listen('site-reviews/modal/closed', ({ event, modal }) => relay('site-reviews/modal/close', modal, event))
    // relay site-reviews/modal/open before the dialog is shown
    whenAttached('modal').then(({ hooks }) => {
        hooks.beforeOpen = (modal, event) => relay('site-reviews/modal/open', modal, event);
    })

    command('site-reviews/excerpts/init', 'GLSR.Review.init(root)', (el) => review(Review => {
        Review.excerpts.init(element(el))
        Review.init() // the review modal too
    }))
    command('site-reviews/modal/init', 'GLSR.Review.init(root)', () => review(Review => Review.init()))
    command('site-reviews/pagination/init', 'GLSR.Review.init(root)', () => review(Review => Review.init()))
    Object.entries(REMOVED).forEach(([name, replacement]) => {
        listen(name, () => report('removed', { name: `Triggering ${name}`, replacement }))
    })
}
