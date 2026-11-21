<?php

namespace GeminiLabs\SiteReviews\Database\Search;

use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Helper;

class SearchPosts extends AbstractSearch
{
    public function posts(): array
    {
        $posts = [];
        foreach ($this->results as $result) {
            $posts[] = get_post($result->id);
        }
        return $posts;
    }

    public function render(): string
    {
        return array_reduce($this->posts(), function ($carry, $post) {
            $title = Helper::ifEmpty(get_the_title($post->ID), _x('(no title)', 'admin-text', 'site-reviews'));
            return $carry.glsr()->build('partials/editor/search-result', [
                'ID' => $post->ID,
                'permalink' => esc_url((string) get_permalink($post->ID)),
                'title' => esc_attr($title),
            ]);
        }, '');
    }

    /**
     * @return string[]
     */
    protected function postStatuses(): array
    {
        $statuses = ['publish'];
        return glsr()->filterArrayUniqueString('search/posts/post_status', $statuses, 'posts');
    }

    /**
     * @return string[]
     */
    protected function postTypes(): array
    {
        $types = array_keys(get_post_types([
            '_builtin' => false,
            'exclude_from_search' => false,
        ]));
        $types[] = 'post';
        $types[] = 'page';
        return glsr()->filterArrayUniqueString('search/posts/post_type', $types);
    }

    protected function searchById(int $searchId): array
    {
        $statuses = $this->postStatuses();
        if (empty($statuses)) {
            return []; // needs at least one post status
        }
        $types = $this->postTypes();
        if (empty($types)) {
            return []; // needs at least one post type
        }
        $query = glsr(Query::class);
        return (array) glsr(Database::class)->dbGetResults(
            $query->sql("
                SELECT p.ID AS id, p.post_title AS name
                FROM table|posts AS p
                WHERE 1=1
                AND p.ID = %d
                AND p.post_type IN ({$query->placeholders($types)})
                AND p.post_status IN ({$query->placeholders($statuses)})
            ", $searchId, ...$types, ...$statuses)
        );
    }

    protected function searchByTerm(string $searchTerm): array
    {
        $statuses = $this->postStatuses();
        if (empty($statuses)) {
            return []; // needs at least one post status
        }
        $types = $this->postTypes();
        if (empty($types)) {
            return []; // needs at least one post type
        }
        $like = '%'.$this->db->esc_like($searchTerm).'%';
        $query = glsr(Query::class);
        $args = [$like, ...$types, ...$statuses, $like]; // order is intentional
        return (array) glsr(Database::class)->dbGetResults(
            $query->sql("
                SELECT p.ID AS id, p.post_title AS name
                FROM table|posts AS p
                WHERE 1=1
                AND p.post_title LIKE %s
                AND p.post_type IN ({$query->placeholders($types)})
                AND p.post_status IN ({$query->placeholders($statuses)})
                ORDER BY p.post_title LIKE %s DESC, p.post_date DESC
                LIMIT 0, 20
            ", ...$args)
        );
    }
}
