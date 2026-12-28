<?php

namespace GeminiLabs\SiteReviews\Integrations\GamiPress\Commands;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Modules\Sanitizer;

class SearchUsers extends AbstractCommand
{
    public const LIMIT = 20;

    public int $page;
    public string $search;

    /**
     * @var \stdClass[]
     */
    protected array $results = [];
    protected int $total = 0;

    public function __construct(string $search, int $page = 1)
    {
        $this->page = max(1, $page);
        $this->search = trim($search);
    }

    public function handle(): void
    {
        $columns = ['display_name', 'ID', 'user_nicename'];
        $args = [
            'blog_id' => 0, // the users of every site
            'count_total' => true,
            'fields' => $columns,
            'number' => static::LIMIT,
            'order' => 'ASC',
            'orderby' => 'display_name',
            'paged' => $this->page,
        ];
        if ('' !== $this->search) {
            $args['search'] = "*{$this->search}*";
            $args['search_columns'] = $columns;
        }
        $query = new \WP_User_Query($args);
        $this->results = $query->get_results();
        $this->total = (int) $query->get_total();
        foreach ($this->results as $user) {
            $user->display_name = glsr(Sanitizer::class)->sanitizeUserName(
                $user->display_name,
                $user->user_nicename
            );
        }
        $this->pass();
    }

    public function response(): array
    {
        return [
            'more_results' => $this->total > static::LIMIT * $this->page,
            'results' => $this->results,
        ];
    }
}
