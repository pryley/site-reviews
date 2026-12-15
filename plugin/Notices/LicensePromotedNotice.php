<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Licensing\License;

class LicensePromotedNotice extends AbstractNotice
{
    protected int $priority = 20; // after the other license banners
    protected string $type = 'banner';

    public function isRelevant(): bool
    {
        $license = glsr(License::class);
        return !$license->isLicensed()
            && '' === $license->premiumKey(); // check if a saved key includes premium
    }

    protected function deferInterval(): int
    {
        return 3 * \WEEK_IN_SECONDS;
    }

    protected function deferVersion(): string
    {
        return glsr()->version('minor');
    }

    protected function isMonitored(): bool
    {
        return true;
    }

    protected function isNoticeScreen(): bool
    {
        if (str_ends_with(glsr_current_screen()->base, '-premium')) {
            return false;
        }
        return parent::isNoticeScreen();
    }
}
