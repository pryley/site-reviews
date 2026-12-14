/**
 * The notices of a screen that doesn't load the admin bundle (the dashboard, Plugins, Updates, the network admin).
 */
import { Notices } from '@/admin/shared/notice.js';

if ('loading' === document.readyState) {
    document.addEventListener('DOMContentLoaded', () => Notices.init(), { once: true })
} else {
    Notices.init()
}
