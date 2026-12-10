<?php

namespace GeminiLabs\SiteReviews\Modules\Html\Tags;

use GeminiLabs\SiteReviews\Helper;

class ReviewTitleTag extends AbstractReviewTag
{
    protected function handle(): string
    {
        if ($this->isHidden()) {
            return '';
        }
        return $this->wrap($this->value(), 'h4');
    }

    protected function value(): string
    {
        return Helper::isEmpty($this->value) ? '' : wptexturize((string) $this->value);
    }
}
