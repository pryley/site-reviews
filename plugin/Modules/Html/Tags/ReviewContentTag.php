<?php

namespace GeminiLabs\SiteReviews\Modules\Html\Tags;

use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeTextHtml;

class ReviewContentTag extends AbstractReviewTag
{
    protected array $valueAttributes = ['data-expanded' => 'false'];

    /**
     * @return string[]
     */
    protected function allowedTags(): array
    {
        return SanitizeTextHtml::DEFAULT_TAGS;
    }

    protected function handle(): string
    {
        if ($this->isHidden()) {
            return '';
        }
        return $this->wrap($this->value(), 'div');
    }

    protected function value(): string
    {
        if ('' === $this->value) {
            return ''; // an excerpt of nothing is an empty paragraph
        }
        $useExcerpts = glsr_get_option('reviews.excerpts', false, 'bool');
        if ($this->isRaw() || !$useExcerpts) {
            return Text::paragraphs($this->value, $this->allowedTags());
        }
        $limit = glsr_get_option('reviews.excerpts_length', 55, 'int');
        return Text::excerpt($this->value, $limit, true, $this->allowedTags());
    }
}
