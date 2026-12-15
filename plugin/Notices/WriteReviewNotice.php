<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Helpers\Svg;

class WriteReviewNotice extends AbstractNotice
{
    protected int $priority = 50;
    protected string $type = 'popup';

    public function isRelevant(): bool
    {
        return true;
    }

    public function render(): void
    {
        if (empty($this->dismissal())) {
            $this->dismiss([ // delay the popup for a week
                'timestamp' => current_time('timestamp') - (\MONTH_IN_SECONDS - \WEEK_IN_SECONDS),
                'version' => '',
            ]);
            return;
        }
        parent::render();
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

    /**
     * The seconds until the popup returns after "Not Now".
     */
    protected function deferInterval(): int
    {
        return empty($this->dismissal()['version']) ? \MONTH_IN_SECONDS : 0; // clicked "Not Now"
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
