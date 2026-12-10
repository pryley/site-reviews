<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Commands\EnqueuePublicAssets;
use GeminiLabs\SiteReviews\Database\PaginationArgs;
use GeminiLabs\SiteReviews\Defaults\PaginationDefaults;
use GeminiLabs\SiteReviews\Modules\Style;

class Pagination
{
    public $args;

    public function __construct(array $args = [])
    {
        $base = get_pagenum_link(1, false); // unescaped
        $args = wp_parse_args($args, compact('base'));
        $args = glsr(PaginationDefaults::class)->restrict($args);
        $parts = explode('?', $base);
        if (wp_is_serving_rest_request() || !PaginationArgs::pagedRequest()->isEmpty()) {
            $parts = []; // this is an AJAX request
        }
        if ($parts[1] ?? false) {
            $format = explode('?', str_replace('%_%', $args['format'], $args['base']));
            $formatQuery = $format[1] ?? '';
            wp_parse_str($formatQuery, $formatArgs);
            wp_parse_str($parts[1], $urlQueryArgs);
            foreach ($formatArgs as $arg => $value) {
                unset($urlQueryArgs[$arg]);
            }
            $verificationKeys = ['review_id', 'verified']; // remove verification keys from pagination URLs
            if (empty(array_diff_key(array_fill_keys($verificationKeys, ''), $urlQueryArgs))) {
                foreach ($verificationKeys as $key) {
                    unset($urlQueryArgs[$key]);
                }
            }
            $args['add_args'] = array_merge($args['add_args'], (array) urlencode_deep($urlQueryArgs));
        }
        $this->args = glsr()->args($args);
    }

    public function build(): string
    {
        if ($this->args->total < 2) { // total pages
            return '';
        }
        if ('loadmore' === $this->args->type) {
            return $this->buildLoadMoreButton();
        }
        return $this->buildPagination();
    }

    public function linkPage(int $page): array
    {
        $format = 1 == $page ? '' : $this->args->format;
        return $this->link('page', [
            'class' => 'page-numbers',
            'data-page' => $page,
            'href' => $this->href($page, $format),
            'text' => trim($this->args->before_page_number.number_format_i18n($page)),
        ]);
    }

    public function linkCurrent(int $page): array
    {
        return $this->link('current', [
            'aria-current' => 'page',
            'class' => 'page-numbers current',
            'data-page' => $page,
            'href' => $this->href($page, $this->args->format),
            'text' => trim($this->args->before_page_number.number_format_i18n($page)),
        ], 'span');
    }

    public function linkDots(): array
    {
        return $this->link('dots', [
            'class' => 'page-numbers dots',
            'text' => __('&hellip;', 'site-reviews'),
        ], 'span');
    }

    public function linkNext(int $page): array
    {
        return $this->link('next', [
            'class' => 'page-numbers next',
            'data-page' => $page,
            'href' => $this->href($page, $this->args->format),
            'text' => $this->args->next_text,
        ]);
    }

    public function linkPrevious(int $page): array
    {
        $format = 2 == $this->args->current ? '' : $this->args->format;
        return $this->link('prev', [
            'class' => 'page-numbers prev',
            'data-page' => $page,
            'href' => $this->href($page, $format),
            'text' => $this->args->prev_text,
        ]);
    }

    public function links(): array
    {
        $args = $this->args;
        $dots = false;
        $minimum = max(0, $args->mid_size * 2);
        $firstPage = min($args->total - $minimum, max(1, $args->current - $args->mid_size));
        $lastPage = min($args->total, max($minimum + 1, $args->current + $args->mid_size));
        $links = [];
        if ($args->total < 2) {
            return $links;
        }
        $links[] = $this->linkPrevious($this->args->current - 1);
        for ($num = 1; $num <= $args->total; ++$num) {
            if ($num === $args->current) {
                $dots = true;
                $links[] = $this->linkCurrent($num);
            } else {
                $hasFirst = $num <= $args->end_size;
                $hasLast = $num > $args->total - $args->end_size;
                if ($hasFirst || ($num >= $firstPage && $num <= $lastPage) || $hasLast) {
                    $dots = true;
                    $links[] = $this->linkPage($num);
                } elseif ($dots && $args->end_size > 0) {
                    $dots = false;
                    $links[] = $this->linkDots();
                }
            }
        }
        $links[] = $this->linkNext($this->args->current + 1);
        return $links;
    }

    protected function buildLoadMoreButton(): string
    {
        if ($this->args->total <= $this->args->current) {
            return '';
        }
        glsr(EnqueuePublicAssets::class)->enqueueButtonStyles();
        return glsr(Template::class)->build('templates/load-more-button', [
            'context' => [
                'class' => glsr(Style::class)->classes('button', 'glsr-button-loadmore'),
                // Custom Text allows a link or a span
                'loading_text' => esc_attr(wp_strip_all_tags(__('Loading, please wait...', 'site-reviews'))),
                'page' => $this->args->current + 1,
                'screen_reader_text' => esc_attr_x('Load more reviews', 'screen reader text', 'site-reviews'),
                'text' => __('Load more', 'site-reviews'),
            ],
        ]);
    }

    protected function buildPagination(): string
    {
        $links = array_filter(wp_list_pluck($this->links(), 'link'));
        $links = implode("\n", $links);
        return glsr(Template::class)->build('templates/pagination', [
            'context' => [
                'links' => glsr()->filterString('paginate_links', $links, $this->args->toArray()),
                'screen_reader_text' => esc_attr_x('Site Reviews navigation', 'screen reader text', 'site-reviews'),
            ],
        ]);
    }

    protected function href(int $page, string $format): string
    {
        $href = str_replace('%_%', $format, $this->args->base);
        $href = str_replace('%#%', (string) $page, $href);
        $href = add_query_arg($this->args->add_args, $href);
        return esc_url(apply_filters('paginate_links', $href));
    }

    protected function link(string $type, array $args, string $tag = 'a'): array
    {
        $builder = glsr(Builder::class);
        if ('prev' === $type && 1 >= $this->args->current) {
            $link = '';
        } elseif ('next' === $type && $this->args->current >= $this->args->total) {
            $link = '';
        } else {
            $link = $builder->build($tag, $args);
        }
        $link = compact('link', 'tag', 'type');
        return glsr()->filterArray('paginate_link', $link, $args, $builder, $this);
    }
}
