<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Database\UserMeta;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Svg;

class WriteReviewNotice extends AbstractNotice
{
    protected int $priority = 50;
    protected string $type = 'popup';

    protected function canRender(): bool
    {
        $dismissed = Arr::consolidate(glsr(UserMeta::class)->get(get_current_user_id(), static::USER_META_KEY));
        if (empty($dismissed[$this->key])) {
            // Delay the popup for a week if it hasn't been dismissed before.
            // The deferInterval is 1 month so we will subtract that (minus 1 week)
            // from the timestamp so that it is triggered again in a week.
            $this->dismiss([
                'timestamp' => current_time('timestamp') - (\MONTH_IN_SECONDS - \WEEK_IN_SECONDS),
                'version' => '',
            ]);
            return false;
        }
        return parent::canRender();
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

    protected function deferInterval(): int
    {
        return \MONTH_IN_SECONDS;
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
