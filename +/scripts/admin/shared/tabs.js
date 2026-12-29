/**
 * The tabs of a plugin page.
 */
const SELECTORS = {
    link: '.glsr-card a, .glsr-tabs__panel .notice a, #glsr-notices a', // the links to a tab of this page
    section: '.glsr-tabs__section',
    subsubsub: '.glsr-subsubsub a',
    tab: 'a.glsr-tabs__tab',
    view: '.glsr-tabs__panel',
};

const param = (href, name) => new URL(href, location.href).searchParams.get(name);

export default class Tabs {
    static init (root = document) {
        root.querySelectorAll('.glsr-tabs__nav').forEach(Tabs.watchWrapping)
        const active = root.querySelector('input[name=_active_tab]');
        const tabs = [...root.querySelectorAll(SELECTORS.tab)];
        const views = [...root.querySelectorAll(SELECTORS.view)];
        if (active && tabs.length && views.length) {
            new Tabs(root, { active, tabs, views })
        }
    }

    // add the is-wrapped class to a row of tabs that wraps
    static watchWrapping (nav) {
        let width = null;
        const update = () => {
            if (width === nav.clientWidth) return;
            width = nav.clientWidth;
            nav.classList.remove('is-wrapped') // measure the row as tabs because the buttons have margins
            const tabs = [...nav.querySelectorAll('.glsr-tabs__tab')];
            nav.classList.toggle('is-wrapped', tabs.some(tab => tab.offsetTop !== tabs[0].offsetTop))
        };
        new ResizeObserver(update).observe(nav)
        update()
    }

    constructor (root, { active, tabs, views }) {
        this.active = active;
        this.referers = [...root.querySelectorAll('input[name=_wp_http_referer]')];
        this.tabs = tabs;
        this.views = views;
        let current = param(location.href, 'tab');
        if (null !== current) {
            this.remember(location.href, current, 'replaceState') // so the Back button returns to this tab
        }
        tabs.forEach((tab, index) => {
            const id = param(tab.href, 'tab');
            if (null === current && 0 === index) {
                current = id;
                this.remember(tab.getAttribute('href'), id, 'replaceState')
            }
            if (current === id) {
                this.show(id)
            }
            tab.addEventListener('click', this.onTab.bind(this))
        })
        root.querySelectorAll(SELECTORS.subsubsub).forEach(link => link.addEventListener('click', this.onTab.bind(this)))
        root.querySelectorAll(SELECTORS.link).forEach(link => link.addEventListener('click', this.onLink.bind(this)))
        window.addEventListener('popstate', this.onPopstate.bind(this))
    }

    onLink (ev) {
        const link = ev.currentTarget;
        const href = link.getAttribute('href');
        const tab = param(href, 'tab');
        if (!tab || param(href, 'page') !== param(location.href, 'page') || param(href, 'postType') !== param(location.href, 'postType')) return;
        ev.preventDefault()
        const current = param(location.href, 'tab');
        this.remember(href, tab)
        this.show(tab)
        if (tab !== current) {
            window.scrollTo(0, 0)
        }
    }

    onPopstate (ev) {
        const { href, tab } = ev.state || {};
        if (href && tab) {
            this.referers.forEach(input => (input.value = href))
            this.show(tab)
        }
    }

    onTab (ev) {
        const el = ev.currentTarget;
        const href = el.getAttribute('href');
        const tab = param(href, 'tab');
        if (!tab) return;
        ev.preventDefault()
        this.remember(href, tab)
        this.show(tab)
        el.blur()
    }

    remember (href, tab, method = 'pushState') {
        history[method]({ href, tab }, '', href)
        this.referers.forEach(input => (input.value = href))
    }

    show (id) {
        const index = this.views.findIndex(view => view.id === id);
        if (-1 === index) return;
        this.active.value = id;
        this.tabs.forEach((tab, i) => tab.classList.toggle('nav-tab-active', i === index))
        this.views.forEach((view, i) => view.classList.toggle('ui-tabs-hide', i !== index))
        this.showSection(this.views[index])
        this.tabs[index].dispatchEvent(new CustomEvent('site-reviews/tab', { bubbles: true, detail: { id, view: this.views[index] } }))
    }

    // show the section of the current subsubsub link
    showSection (view) {
        const links = [...view.querySelectorAll(SELECTORS.subsubsub)];
        const sub = param(location.href, 'sub');
        let active = Math.max(0, links.findIndex(link => param(link.href, 'sub') === sub));
        links.forEach((link, index) => link.classList.toggle('current', index === active))
        view.querySelectorAll(SELECTORS.section).forEach((section, index) => section.classList.toggle('ui-tabs-hide', index !== active))
    }
}
