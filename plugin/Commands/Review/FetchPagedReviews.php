<?php

namespace GeminiLabs\SiteReviews\Commands\Review;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Defaults\SiteReviewsDefaults;
use GeminiLabs\SiteReviews\Modules\Html\ReviewsHtml;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Shortcodes\SiteReviewsShortcode;

class FetchPagedReviews extends AbstractCommand
{
    public $request;

    protected ?ReviewsHtml $html = null;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    public function handle(): void
    {
        glsr()->store(glsr()->paged_handle, $this->request->toArray());
        $atts = array_diff_key( // remove the guarded shortcode options
            $this->request->cast('atts', 'array'),
            array_flip(glsr(SiteReviewsDefaults::class)->property('guarded'))
        );
        $this->html = glsr(SiteReviewsShortcode::class)
            ->normalize($atts)
            ->buildReviewsHtml();
        $this->pass();
    }

    public function html(): ?ReviewsHtml
    {
        return $this->html;
    }

    public function response(): array
    {
        if (is_null($this->html)) {
            return [];
        }
        return [
            'max_num_pages' => $this->html->max_num_pages,
            'pagination' => $this->html->getPagination(false), // don't wrap
            'reviews' => $this->html->getReviews(),
        ];
    }
}
