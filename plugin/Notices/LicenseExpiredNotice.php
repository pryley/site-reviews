<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Licensing\License;

class LicenseExpiredNotice extends AbstractNotice
{
    protected string $type = 'banner';

    public function isRelevant(): bool
    {
        return glsr(License::class)->isExpired();
    }

    protected function deferVersion(): string
    {
        return glsr()->version('minor');
    }

    protected function isMonitored(): bool
    {
        return true;
    }
}
