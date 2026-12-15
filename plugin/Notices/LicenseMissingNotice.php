<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Licensing\License;

class LicenseMissingNotice extends AbstractNotice
{
    protected string $type = 'banner';

    public function isRelevant(): bool
    {
        return glsr(License::class)->isMissing();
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
