<?php

namespace GeminiLabs\SiteReviews\Modules\Html\Tags;

use GeminiLabs\SiteReviews\Modules\Html\Builder;
use GeminiLabs\SiteReviews\Modules\Rating;

class SummaryPercentagesTag extends AbstractSummaryTag
{
    protected function handle(): string
    {
        if ($this->isHidden()) {
            return '';
        }
        return $this->wrap($this->value());
    }

    protected function ratingBar(int $level, array $percentages): string
    {
        return glsr(Builder::class)->span([
            'class' => 'glsr-summary-bar-background',
            'style' => "--glsr-bar-percent:{$percentages[$level]};",
        ]);
    }

    protected function ratingInfo(int $level, array $percentages): string
    {
        return glsr(Builder::class)->span([
            'class' => 'glsr-summary-bar-percent',
            'data-percent' => $percentages[$level],
            'data-reviews' => $this->ratings[$level],
        ]);
    }

    protected function ratingLabel(int $level): string
    {
        $label = $this->args->get("labels.{$level}");
        return glsr(Builder::class)->span([
            'class' => 'glsr-summary-bar-label',
            'text' => $label,
        ]);
    }

    protected function value(): string
    {
        $percentages = array_map(
            fn ($percent) => "{$percent}%",
            glsr(Rating::class)->percentages($this->ratings)
        );
        $ratingRange = range(Rating::max(), 1);
        return array_reduce($ratingRange, function ($carry, $level) use ($percentages) {
            $label = $this->ratingLabel($level);
            $bar = $this->ratingBar($level, $percentages);
            $info = $this->ratingInfo($level, $percentages);
            $value = $label.$bar.$info;
            $value = glsr()->filterString('summary/wrap/bar', $value, $this->args, [
                'info' => wp_strip_all_tags($info, true), // deprecated in v8.0.0
                'rating' => $level,
            ]);
            return $carry.glsr(Builder::class)->div([
                'class' => 'glsr-summary-bar',
                'data-level' => $level,
                'text' => $value,
            ]);
        }, '');
    }
}
