<?php

namespace GeminiLabs\SiteReviews\Modules\Html\Tags;

use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Modules\Html\Builder;

class ReviewContentTag extends ReviewTag
{
    protected function handle(): string
    {
        if ($this->isHidden()) {
            return '';
        }
        return $this->wrap($this->value(), 'div');
    }

    protected function text(): string
    {
        if ('' === $this->value) {
            return ''; // an excerpt of nothing is an empty paragraph
        }
        $useExcerpts = glsr_get_option('reviews.excerpts', false, 'bool');
        if ($this->isRaw() || !$useExcerpts) {
            return Text::text($this->value);
        }
        $limit = glsr_get_option('reviews.excerpts_length', 55, 'int');
        return Text::excerpt($this->value, $limit);
    }

    protected function value(): string
    {
        add_filter('site-reviews/sanitize/allowed-html', '__return_empty_array', \PHP_INT_MAX);
        $value = $this->text();
        remove_filter('site-reviews/sanitize/allowed-html', '__return_empty_array', \PHP_INT_MAX);
        return $value;
    }

    protected function wrapValue(string $tag, string $value): string
    {
        return glsr(Builder::class)->$tag([
            'class' => 'glsr-tag-value',
            'data-expanded' => 'false',
            'text' => $value,
        ]);
    }
}
