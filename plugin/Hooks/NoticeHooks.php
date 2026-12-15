<?php

namespace GeminiLabs\SiteReviews\Hooks;

use GeminiLabs\SiteReviews\Controllers\NoticeController;

class NoticeHooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(NoticeController::class, [
            ['activatePlugin', 'current_screen'],
            ['injectAfterNotices', 'admin_notices', \PHP_INT_MAX],
            ['injectBeforeNotices', 'admin_notices', -9999],
            ['renderNotices', 'admin_notices'],
            ['renderNotices', 'network_admin_notices'],
        ]);
    }
}
