<?php

namespace GeminiLabs\SiteReviews\Database\Search;

use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;

class SearchAssignedPosts extends AbstractSearch
{
    public function posts(): array
    {
        $posts = [];
        foreach ($this->results as $result) {
            $posts[] = get_post($result->id);
        }
        return $posts;
    }

    /**
     * @return string[]
     */
    protected function postStatuses(): array
    {
        $statuses = array_keys(get_post_stati([
            'protected' => true,
            'show_in_admin_all_list' => true,
        ]));
        $statuses[] = 'private';
        $statuses[] = 'publish';
        return glsr()->filterArrayUniqueString('search/posts/post_status', $statuses, 'assigned_posts');
    }

    protected function searchById(int $searchId): array
    {
        $statuses = $this->postStatuses();
        if (empty($statuses)) {
            return []; // needs at least one post status
        }
        $query = glsr(Query::class);
        return (array) glsr(Database::class)->dbGetResults(
            $query->sql("
                SELECT p.ID as id, p.post_title as name
                FROM table|posts AS p
                INNER JOIN table|assigned_posts AS ap ON (ap.post_id = p.ID)
                WHERE 1=1
                AND ap.post_id = %d
                AND p.post_status IN ({$query->placeholders($statuses)})
                GROUP BY p.ID
            ", $searchId, ...$statuses)
        );
    }

    protected function searchByTerm(string $searchTerm): array
    {
        $statuses = $this->postStatuses();
        if (empty($statuses)) {
            return []; // needs at least one post status
        }
        $query = glsr(Query::class);
        $like = '%'.$this->db->esc_like($searchTerm).'%';
        $args = [$like, ...$statuses, $like]; // order is intentional
        return (array) glsr(Database::class)->dbGetResults(
            $query->sql("
                SELECT p.ID as id, p.post_title as name
                FROM table|posts AS p
                INNER JOIN table|assigned_posts AS ap ON (ap.post_id = p.ID)
                WHERE 1=1
                AND p.post_title LIKE %s
                AND p.post_status IN ({$query->placeholders($statuses)})
                GROUP BY p.ID
                ORDER BY p.post_title LIKE %s DESC, p.post_date DESC
                LIMIT 20
            ", ...$args)
        );
    }
}
