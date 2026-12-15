<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Licensing\License;
use GeminiLabs\SiteReviews\Licensing\LicenseRow;

/**
 * Shown for a saved premium key when premium is not installed.
 */
class LicensePremiumNotice extends AbstractNotice
{
    protected string $type = 'banner';

    public function isRelevant(): bool
    {
        return '' !== glsr(License::class)->premiumKey() // cached daily
            && !glsr(LicenseRow::class)->isOnDisk();
    }

    protected function deferVersion(): string
    {
        return glsr()->version('minor');
    }

    protected function hasPermission(): bool
    {
        return current_user_can('install_plugins');
    }

    protected function isMonitored(): bool
    {
        return true;
    }

    protected function isNoticeScreen(): bool
    {
        if (str_ends_with(glsr_current_screen()->base, '-settings')) {
            return false; // the page it links to
        }
        return parent::isNoticeScreen();
    }
}
