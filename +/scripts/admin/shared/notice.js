/** global: jQuery */

import { fadeOut } from '@/public/core/index.js';
import Request from '@/public/modules/request/request.js';

/**
 * The notices, the banner and the popup of a plugin screen.
 */
class Notices {
    static init (root = document) {
        root.querySelectorAll('.glsr-notice[data-notice]').forEach(notice => notice.addEventListener('click', Notices.onDismiss))
        document.addEventListener('click', Notices.onToggleDetails)
        Notices.showBanner(root)
        Notices.showPopup(root)
    }

    // the container of the request's notices
    static container () {
        let container = document.getElementById('glsr-notices');
        if (!container) {
            container = document.createElement('div');
            container.id = 'glsr-notices';
            container.dataset.added = ''; // mark the container as added here
            document.querySelector('hr.wp-header-end')?.after(container)
        }
        return container;
    }

    static onDismiss (ev) {
        const el = ev.target.closest('.notice-dismiss, .glsr-notice__buttons > *');
        if (!el) return;
        const notice = ev.currentTarget;
        Notices.remove(notice)
        const until = el.dataset.dismiss;
        Request.send({
            body: 'interval' === until ? { until } : undefined,
            method: 'interval' === until ? 'PUT' : 'DELETE',
            path: `plugin/notices/${notice.dataset.notice}`,
        })
    }

    // toggle the details of WordPress's bulk action notice
    static onToggleDetails (ev) {
        const button = ev.target.closest('.bulk-action-notice button.button-link');
        if (!button) return;
        button.classList.toggle('bulk-action-errors-collapsed')
        button.setAttribute('aria-expanded', String(!button.classList.contains('bulk-action-errors-collapsed')))
        button.closest('.bulk-action-notice').querySelector('.bulk-action-errors')?.classList.toggle('hidden')
    }

    static async remove (notice) {
        if (notice.classList.contains('glsr-notice--popup')) {
            notice.addEventListener('transitionend', () => notice.remove(), { once: true })
            window.setTimeout(() => notice.classList.add('is-closing'), 50)
            return;
        }
        await fadeOut(notice, 100)
        notice.remove()
    }

    static showBanner (root) {
        const banner = root.querySelector('.glsr-notice--banner');
        const header = document.getElementById('glsr-page-header');
        if (banner && header) {
            header.prepend(banner)
            window.setTimeout(() => Notices.slideDown(banner), 1000)
        }
    }

    static showPopup (root) {
        const popup = root.querySelector('.glsr-notice--popup');
        if (popup) {
            popup.classList.add('is-closing')
            Notices.container().prepend(popup)
            window.setTimeout(() => popup.classList.remove('is-closing'), 1000)
        }
    }

    static slideDown (el) {
        el.style.display = 'block'; // the stylesheet hides the banner
        const { height, paddingBottom, paddingTop } = getComputedStyle(el);
        el.animate?.([
            { height: 0, overflow: 'hidden', paddingBottom: 0, paddingTop: 0 },
            { height, overflow: 'hidden', paddingBottom, paddingTop },
        ], { duration: 400, easing: 'ease' })
    }
}

// the HTML tags allowed in a notice
const ALLOWED_HTML = {
    a: ['class', 'data-*', 'href', 'rel', 'target'],
    br: [],
    code: [],
    em: [],
    mark: [],
    span: ['class'],
    strong: [],
};

/**
 * Add a notice with a level. The message is read as HTML and only its allowed tags are kept.
 */
const add = (level, message) => {
    const el = document.createElement('div');
    el.className = `notice notice-${level} inline is-dismissible`;
    const p = document.createElement('p');
    p.append(...nodes(message))
    el.append(p)
    show(container => container.replaceChildren(el))
}

// get the element with its allowed attributes
const elementOf = (el) => {
    const tag = el.localName;
    if (!Object.hasOwn(ALLOWED_HTML, tag) || ('a' === tag && !isLink(el))) return null;
    const allowed = document.createElement(tag);
    el.getAttributeNames()
        .filter(name => ALLOWED_HTML[tag].includes(name.replace(/^data-[a-z0-9_-]+$/, 'data-*')))
        .forEach(name => allowed.setAttribute(name, el.getAttribute(name)))
    if ('_blank' === allowed.getAttribute('target')) {
        allowed.setAttribute('rel', 'noopener noreferrer')
    }
    allowed.append(...nodesOf(el))
    return allowed;
}

/**
 * Add a notice with an error level.
 */
const error = (message) => add('error', message)

// check if the link has an http or https URL
const isLink = (el) => {
    const href = el.getAttribute('href');
    if (null === href || !URL.canParse(href, window.location.href)) return false;
    return ['http:', 'https:'].includes(new URL(href, window.location.href).protocol);
}

/**
 * The text and allowed elements of a message read as HTML.
 */
const nodes = (message) => nodesOf(new DOMParser().parseFromString(String(message ?? ''), 'text/html').body)

// get the text and allowed elements of the message
const nodesOf = (parent) => [...parent.childNodes].flatMap(node => {
    if (3 === node.nodeType) return [document.createTextNode(node.textContent)]; // a text node
    if (1 !== node.nodeType || node.matches('script, style')) return [];
    const allowed = elementOf(node);
    if (allowed) return [allowed];
    const space = node.matches('div, li, p') ? [document.createTextNode(' ')] : [];
    return [...nodesOf(node), ...space];
})

/**
 * Show the notices of a response.
 */
const render = (notices) => {
    if (!notices) return;
    show(container => { container.innerHTML = notices })
}

// replace the notices in the container
const show = (fill) => {
    const container = Notices.container();
    if ('added' in container.dataset) {
        document.querySelector('#message.notice')?.remove() // remove WordPress's message from before the request
    }
    fill(container)
    if ('function' === typeof jQuery) {
        jQuery(document).trigger('wp-updates-notice-added') // WordPress triggers it through jQuery
    }
    window.scrollTo({ behavior: 'smooth', top: 0 })
}

export { Notices, nodes }

export default { add, error, render }
