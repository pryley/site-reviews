/**
 * The footer notice of a plugin screen.
 */
export default class FooterNotice {
    static init (root = document) {
        if (root.querySelector('.glsr-notice-footer')) {
            document.getElementById('wpbody-content')?.classList.add('has-footer-notice')
        }
    }
}
