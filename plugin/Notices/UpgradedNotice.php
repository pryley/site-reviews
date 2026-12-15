<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Helpers\Svg;

class UpgradedNotice extends AbstractNotice
{
    protected int $priority = 10;
    protected string $type = 'popup';

    public function isRelevant(): bool
    {
        return '0.0.0' !== glsr(OptionManager::class)->get('version_upgraded_from');
    }

    protected function data(): array
    {
        return [
            'icon' => glsr(Svg::class)->get(glsr()->id.'/menu-icon', [
                'fill' => '#fff',
                'size' => 26,
            ]),
        ];
    }

    protected function deferVersion(): string
    {
        return glsr()->version('major');
    }

    protected function isDismissible(): bool
    {
        return false;
    }

    protected function isMonitored(): bool
    {
        return true;
    }
}
