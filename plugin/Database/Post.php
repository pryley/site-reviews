<?php

namespace GeminiLabs\SiteReviews\Database;

use GeminiLabs\SiteReviews\Helper;

class Post
{
    public function create(array $data, bool $fireHooks = true): int
    {
        $result = wp_insert_post(wp_slash($data), true, $fireHooks); // expects slashed data
        if (is_wp_error($result)) {
            glsr_log()->error($result->get_error_message())->debug($data);
            return 0;
        }
        return $result;
    }

    /**
     * @param mixed $postId
     */
    public function delete($postId, bool $force = true): bool
    {
        $postId = $this->postId($postId);
        if (empty($postId)) {
            return false; // otherwise it triggers _doing_it_wrong()
        }
        return wp_delete_post($postId, $force) instanceof \WP_Post;
    }

    /**
     * @param mixed $postId
     */
    public function get($postId): ?\WP_Post
    {
        $postId = $this->postId($postId);
        if (empty($postId)) {
            return null;
        }
        $post = get_post($postId);
        return $post instanceof \WP_Post ? $post : null;
    }

    /**
     * @param mixed $postId
     */
    public function relate($postId, array $terms, string $taxonomy = ''): array
    {
        $postId = $this->postId($postId);
        if (empty($postId)) {
            return [];
        }
        $result = wp_set_object_terms($postId, wp_slash($terms), $taxonomy ?: glsr()->taxonomy); // expects slashed data
        if (is_wp_error($result)) {
            glsr_log()->error($result->get_error_message());
            return [];
        }
        return $result;
    }

    /**
     * @param mixed $postId
     */
    public function trash($postId): bool
    {
        $postId = $this->postId($postId);
        if (empty($postId)) {
            return false; // otherwise WordPress trashes the global post
        }
        return wp_trash_post($postId) instanceof \WP_Post;
    }

    public function update(int $postId, array $data, bool $fireHooks = true): int
    {
        $values = wp_parse_args(['ID' => $postId], $data);
        $result = wp_update_post(wp_slash($values), true, $fireHooks); // expects slashed data
        if (is_wp_error($result)) {
            glsr_log()->error($result->get_error_message());
            return 0;
        }
        return $result;
    }

    /**
     * @param mixed $postId
     */
    protected function postId($postId): int
    {
        if (is_numeric($postId) || $postId instanceof \WP_Post) {
            return Helper::getPostId($postId);
        }
        return 0; // skip our placeholder values
    }
}
