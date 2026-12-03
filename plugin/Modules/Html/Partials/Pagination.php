<?php

namespace GeminiLabs\SiteReviews\Modules\Html\Partials;

use GeminiLabs\SiteReviews\Commands\EnqueuePublicAssets;
use GeminiLabs\SiteReviews\Contracts\PartialContract;
use GeminiLabs\SiteReviews\Defaults\PaginationDefaults;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Html\Template;
use GeminiLabs\SiteReviews\Modules\Paginate;
use GeminiLabs\SiteReviews\Modules\Style;

class Pagination implements PartialContract
{
    protected array $args = [];

    public function build(array $args = []): string
    {
        $this->args = $this->normalize($args);
        if ($this->args['total'] < 2) { // total pages
            return '';
        }
        return 'loadmore' === $this->args['type']
            ? $this->buildLoadMoreButton()
            : $this->buildPagination();
    }

    protected function buildLoadMoreButton(): string
    {
        if ($this->args['total'] <= $this->args['current']) {
            return '';
        }
        glsr(EnqueuePublicAssets::class)->enqueueButtonStyles();
        return glsr(Template::class)->build('templates/load-more-button', [
            'context' => [
                'class' => glsr(Style::class)->classes('button', 'glsr-button-loadmore'),
                // Custom Text allows a link or a span
                'loading_text' => esc_attr(wp_strip_all_tags(__('Loading, please wait...', 'site-reviews'))),
                'page' => $this->args['current'] + 1,
                'screen_reader_text' => esc_attr_x('Load more reviews', 'screen reader text', 'site-reviews'),
                'text' => __('Load more', 'site-reviews'),
            ],
        ]);
    }

    protected function buildPagination(): string
    {
        return glsr(Template::class)->build('templates/pagination', [
            'context' => [
                'links' => glsr()->filterString('paginate_links', $this->paginatedLinks(), $this->args),
                'screen_reader_text' => esc_attr_x('Site Reviews navigation', 'screen reader text', 'site-reviews'),
            ],
        ]);
    }

    protected function paginatedLinks(): string
    {
        $links = (new Paginate($this->args))->links();
        $links = array_filter(wp_list_pluck($links, 'link'));
        return implode("\n", $links);
    }

    protected function normalize(array $args): array
    {
        if ($baseUrl = Arr::get($args, 'baseUrl')) {
            $args['base'] = $baseUrl.'%_%';
        }
        $args = wp_parse_args(array_filter($args), [
            'current' => Helper::getPageNumber(),
            'total' => 1,
        ]);
        return glsr(PaginationDefaults::class)->merge($args);
    }
}
