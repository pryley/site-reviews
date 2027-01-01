/**
 * The text controls of a screen that doesn't load the admin bundle.
 */
import TextControls from '@/admin/settings/text-controls.js';
import Tooltip from '@/admin/shared/tooltip.js';

const init = () => {
    TextControls.init()
    Tooltip.init()
};

if ('loading' === document.readyState) {
    document.addEventListener('DOMContentLoaded', init, { once: true })
} else {
    init()
}
