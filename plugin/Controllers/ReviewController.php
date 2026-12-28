<?php

namespace GeminiLabs\SiteReviews\Controllers;

use GeminiLabs\SiteReviews\Commands\Review\AssignPosts;
use GeminiLabs\SiteReviews\Commands\Review\AssignTerms;
use GeminiLabs\SiteReviews\Commands\Review\AssignUsers;
use GeminiLabs\SiteReviews\Commands\Review\BulkUpdateReview;
use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Commands\Review\ToggleStatus;
use GeminiLabs\SiteReviews\Commands\Review\UnassignPosts;
use GeminiLabs\SiteReviews\Commands\Review\UnassignTerms;
use GeminiLabs\SiteReviews\Commands\Review\UnassignUsers;
use GeminiLabs\SiteReviews\Commands\Review\UpdateReviewDetails;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Cache;
use GeminiLabs\SiteReviews\Database\CountManager;
use GeminiLabs\SiteReviews\Database\Post;
use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Defaults\RatingDefaults;
use GeminiLabs\SiteReviews\Defaults\ReviewDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Modules\Html\Attributes;
use GeminiLabs\SiteReviews\Modules\Html\HtmlParser;
use GeminiLabs\SiteReviews\Modules\Html\ReviewHtml;
use GeminiLabs\SiteReviews\Modules\Queue;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Review;

class ReviewController extends AbstractController
{
    /**
     * The ids of the reviews assigned to a post or user that is about to be deleted.
     *
     * @var array<string, int[]>
     */
    protected array $assignedReviewIds = [];

    /**
     * @param \WP_Post[] $posts
     *
     * @return \WP_Post[]
     *
     * @filter the_posts
     */
    public function filterPostsToCacheReviews(array $posts): array
    {
        $reviews = array_filter($posts, fn ($post) => glsr()->post_type === $post->post_type);
        if ($postIds = wp_list_pluck($reviews, 'ID')) {
            glsr(Query::class)->reviews([], $postIds); // this caches the associated Review objects
        }
        return $posts;
    }

    /**
     * Protect the review excerpt used on the All Reviews page.
     *
     * @filter get_the_excerpt
     */
    public function filterReviewExcerpt(string $excerpt, \WP_Post $post): string
    {
        if ('' !== trim($excerpt) || glsr()->post_type !== $post->post_type) {
            return $excerpt;
        }
        $text = Text::escapeShortcodes((new HtmlParser($post->post_content))->html([]));
        /* translators: Maximum number of words used in a post excerpt. */
        $length = (int) apply_filters('excerpt_length', (int) _x('55', 'excerpt_length')); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- WordPress's own string, as wp_trim_excerpt() reads it
        return wp_trim_words($text, $length, apply_filters('excerpt_more', ' [&hellip;]'));
    }

    /**
     * @filter wp_insert_post_data
     */
    public function filterReviewPostData(array $data, array $sanitized): array
    {
        if (empty($sanitized['ID']) || empty($sanitized['action']) || glsr()->post_type !== Arr::get($sanitized, 'post_type')) {
            return $data;
        }
        if (!empty(filter_input(\INPUT_GET, 'bulk_edit'))) {
            if (is_numeric(filter_input(\INPUT_GET, 'post_author'))) {
                $data['post_author'] = filter_input(\INPUT_GET, 'post_author');
            } else {
                unset($data['post_author']);
            }
        }
        if (is_numeric(filter_input(\INPUT_POST, 'post_author_override'))) {
            // use the value from the author meta box
            $data['post_author'] = filter_input(\INPUT_POST, 'post_author_override');
        }
        return $data;
    }

    /**
     * Sanitize the title and content of a review that is saved.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $postarr
     * @param array<string, mixed> $unsanitizedPostarr
     *
     * @filter wp_insert_post_data
     */
    public function filterReviewText(array $data, array $postarr, array $unsanitizedPostarr): array
    {
        $postType = (string) ($data['post_type'] ?? '');
        $parentId = (int) ($data['post_parent'] ?? 0);
        $isRevision = 'revision' === $postType
            // the names WordPress gives a revision
            && in_array($data['post_name'] ?? '', ["{$parentId}-autosave-v1", "{$parentId}-revision-v1"], true)
            && glsr()->post_type === get_post_type($parentId);
        if (glsr()->post_type !== $postType && !$isRevision) {
            return $data;
        }
        $postId = (int) ($postarr['ID'] ?? 0);
        $storedId = $isRevision ? $parentId : $postId;
        $keys = glsr(ReviewDefaults::class)->property('sanitize');
        foreach (['post_content' => 'content', 'post_title' => 'title'] as $field => $key) {
            if (!array_key_exists($field, $unsanitizedPostarr)) {
                continue;
            }
            $posted = wp_unslash(Cast::toString($unsanitizedPostarr[$field]));
            if ($storedId > 0 && $posted === get_post_field($field, $storedId, 'raw')) {
                continue; // the text hasn't changed
            }
            $value = (string) (new Sanitizer([$key => $posted], [$key => $keys[$key]]))->run()[$key];
            if ($value === $posted) {
                continue; // skip a value the sanitizer didn't change
            }
            $value = wp_unslash(sanitize_post_field($field, wp_slash($value), $postId, 'db'));
            $data[$field] = wp_slash($value);
        }
        return $data;
    }

    /**
     * @filter site-reviews/rendered/template/review
     */
    public function filterReviewTemplate(string $template, array $data): string
    {
        $attributes = array_filter([
            'data-id' => $data['review']['ID'] ?? 0,
            'data-type' => $data['review']['type'] ?? 'local',
            'data-pinned' => $data['review']['is_pinned'] ?? 0,
            'data-verified' => $data['review']['is_verified'] ?? 0,
        ]);
        $attributes = glsr(Attributes::class)->div($attributes)->toString();
        $search = 'id="review-';
        return str_replace($search, "{$attributes} {$search}", $template);
    }

    /**
     * @filter site-reviews/query/sql/clause/operator
     */
    public function filterSqlClauseOperator(string $operator): string
    {
        $operators = ['loose' => 'OR', 'strict' => 'AND'];
        return Arr::get($operators, glsr_get_option('reviews.assignment', 'strict', 'string'), $operator);
    }

    /**
     * @filter site-reviews/review/build/after
     */
    public function filterTemplateTags(array $tags, Review $review, ReviewHtml $reviewHtml): array
    {
        $tags['assigned_links'] = $reviewHtml->buildTemplateTag($review, 'assigned_links', $review->assigned_posts);
        return $tags;
    }

    /**
     * Assign and unassign the categories of a review.
     *
     * @action set_object_terms
     */
    public function onAfterChangeAssignedTerms(
        int $postId,
        array $terms,
        array $newTTIds,
        string $taxonomy,
        bool $append,
        array $oldTTIds,
    ): void {
        if (glsr()->taxonomy !== $taxonomy || !Review::isReview($postId)) {
            return;
        }
        $review = glsr(ReviewManager::class)->get($postId);
        $this->execute(new UnassignTerms($review, $this->termIds(Arr::removed($oldTTIds, $newTTIds))));
        $this->execute(new AssignTerms($review, $this->termIds(Arr::added($oldTTIds, $newTTIds))));
    }

    /**
     * Update the review or assigned post whose status changed.
     *
     * @action transition_post_status
     */
    public function onAfterChangeStatus(string $new, string $old, ?\WP_Post $post): void
    {
        if (is_null($post)) {
            return; // skip a null post from a plugin
        }
        if (in_array($old, ['new', $new])) {
            return;
        }
        if (Review::isReview($post)) {
            $isAutoDraft = 'auto-draft' === $old && 'auto-draft' !== $new;
            if ($isAutoDraft) {
                glsr(ReviewManager::class)->createFromPost($post->ID);
            }
            $isPublished = 'publish' === $new;
            glsr(Database::class)->update('ratings', ['is_approved' => (int) $isPublished], ['review_id' => $post->ID]);
            glsr(Cache::class)->delete($post->ID, 'reviews');
            glsr(CountManager::class)->recalculate();
            $review = glsr_get_review($post->ID);
            if ($isAutoDraft) {
                $this->execute(new UpdateReviewDetails($review, $post));
                return; // transition hooks should only fire on existing reviews
            }
            if ('publish' === $new) {
                glsr()->action('review/approved', $review, $old, $new);
            } elseif ('pending' === $new) {
                glsr()->action('review/unapproved', $review, $old, $new);
            } elseif ('trash' === $new) {
                glsr()->action('review/trashed', $review, $old, $new);
            }
            glsr()->action('review/transitioned', $review, $new, $old);
        } else {
            glsr(ReviewManager::class)->updateAssignedPost($post->ID);
        }
    }

    /**
     * Unassign the categories that WordPress removed from a review.
     *
     * @action deleted_term_relationships
     */
    public function onAfterRemoveAssignedTerms(int $postId, array $ttIds, string $taxonomy): void
    {
        if (glsr()->taxonomy !== $taxonomy || !Review::isReview($postId)) {
            return;
        }
        $review = glsr(ReviewManager::class)->get($postId);
        $this->execute(new UnassignTerms($review, $this->termIds($ttIds)));
    }

    /**
     * Approve a review from its row action link when ajax is not working.
     *
     * @action admin_action_approve
     */
    public function onApprove(): void
    {
        if (glsr()->id === filter_input(\INPUT_GET, 'plugin')) {
            check_admin_referer('approve-review_'.($postId = $this->getPostId()));
            $this->execute(new ToggleStatus(new Request([
                'post_id' => $postId,
                'status' => 'publish',
            ])));
            wp_safe_redirect(wp_get_referer());
            glsr_exit();
        }
    }

    /**
     * Remember the reviews assigned to a post that is about to be deleted.
     *
     * @action before_delete_post
     */
    public function onBeforeDeletePost(int $postId, ?\WP_Post $post = null): void
    {
        $postType = get_post_type($post ?? $postId);
        if (in_array($postType, [glsr()->post_type, 'revision'])) {
            return;
        }
        $this->assignedReviewIds["post_{$postId}"] = glsr(Query::class)->reviewIds([
            'assigned_posts' => $postId,
            'per_page' => -1,
            'status' => 'all',
        ]);
    }

    /**
     * Remember the reviews assigned to a user that is about to be deleted.
     *
     * @action delete_user
     */
    public function onBeforeDeleteUser(int $userId): void
    {
        $this->assignedReviewIds["user_{$userId}"] = glsr(Query::class)->reviewIds([
            'assigned_users' => $userId,
            'per_page' => -1,
            'status' => 'all',
        ]);
    }

    /**
     * Assign and unassign the posts of a review.
     *
     * @action site-reviews/review/updated/post_ids
     */
    public function onChangeAssignedPosts(Review $review, array $postIds = []): void
    {
        $this->execute(new UnassignPosts($review, Arr::removed($review->assigned_posts, $postIds)));
        $this->execute(new AssignPosts($review, Arr::added($review->assigned_posts, $postIds)));
    }

    /**
     * Assign and unassign the users of a review.
     *
     * @action site-reviews/review/updated/user_ids
     */
    public function onChangeAssignedUsers(Review $review, array $userIds = []): void
    {
        $this->execute(new UnassignUsers($review, Arr::removed($review->assigned_users, $userIds)));
        $this->execute(new AssignUsers($review, Arr::added($review->assigned_users, $userIds)));
    }

    /**
     * Assign the posts and users of a created review.
     *
     * @action site-reviews/review/created
     */
    public function onCreatedReview(Review $review, CreateReview $command): void
    {
        $this->execute(new AssignPosts($review, $command->assigned_posts));
        $this->execute(new AssignUsers($review, $command->assigned_users));
    }

    /**
     * Insert the ratings row of a created review and save its categories and excluded fields.
     *
     * @action site-reviews/review/create
     */
    public function onCreateReview(int $postId, CreateReview $command): void
    {
        $values = glsr()->args($command->toArray()); // this filters the values
        $data = glsr(RatingDefaults::class)->restrict($values->toArray());
        $data['review_id'] = $postId;
        $data['is_approved'] = 'publish' === get_post_status($postId);
        $data['score'] = max(0, $values->cast('score', 'int'));
        if (false === glsr(Database::class)->insert('ratings', $data)) {
            glsr_log()->error('A review could not be created. Here are some things to try which may fix the problem:'.
                \PHP_EOL.'1. First, deactivate Site Reviews and then reactivate it (this should fix any broken database table indexes).'.
                \PHP_EOL.'2. Next, hold down the ALT key (Option key if using a Mac) and run the Migrate Plugin tool.'.
                \PHP_EOL.'3. Finally, run the "Repair Review Relations" tool.'.
                \PHP_EOL.'4. If the problem persists, please use the "Contact Support" section on the Help page.'
            );
            glsr_log()->debug($data);
            glsr(Post::class)->delete($postId); // remove post as review was not created
            return;
        }
        glsr(Post::class)->relate($postId, $values->assigned_terms);
        $excluded = Cast::toArray($command->request()->excluded);
        if (!empty($excluded)) { // save the fields hidden in the review form
            glsr(PostMeta::class)->set($postId, '_excluded', $excluded);
        }
    }

    /**
     * Delete the assigned_posts rows of a deleted post and purge the cache of its reviews.
     *
     * @action deleted_post
     */
    public function onDeletePost(int $postId, \WP_Post $post): void
    {
        if (glsr()->post_type === $post->post_type) {
            $this->onDeleteReview($postId);
            return;
        }
        glsr(Database::class)->delete('assigned_posts', ['post_id' => $postId]);
        $this->purgeAssignedReviews("post_{$postId}");
    }

    /**
     * @see $this->onDeletePost()
     */
    public function onDeleteReview(int $reviewId): void
    {
        glsr(ReviewManager::class)->deleteRating($reviewId); // always purges the cache
    }

    /**
     * Delete the assigned_users rows of a deleted user and purge the cache of its reviews.
     *
     * @see $this->onDeletePost()
     *
     * @action deleted_user
     */
    public function onDeleteUser(int $userId = 0): void
    {
        glsr(Database::class)->delete('assigned_users', ['user_id' => $userId]);
        $this->purgeAssignedReviews("user_{$userId}");
    }

    /**
     * Update a review that is edited on the All Reviews or Edit Review page.
     *
     * @action post_updated
     */
    public function onEditReview(int $postId, ?\WP_Post $post, ?\WP_Post $oldPost): void
    {
        if (is_null($post) || is_null($oldPost)) {
            return; // skip a null post from a plugin
        }
        if ('auto-draft' === $oldPost->post_status) {
            return; // onAfterChangeStatus creates the ratings row
        }
        if (!glsr()->can('edit_posts') || !$this->isEditedReview($post, $oldPost)) {
            return;
        }
        if (glsr()->id === filter_input(\INPUT_GET, 'plugin')) {
            return; // the fallback approve/unapprove action is being run
        }
        if (!in_array(glsr_current_screen()->base, ['edit', 'post'])) {
            return; // only run on the edit and post screens
        }
        $review = glsr(ReviewManager::class)->get($postId);
        $command = 'edit' === glsr_current_screen()->base
            ? new BulkUpdateReview($review, $oldPost)
            : new UpdateReviewDetails($review, $oldPost);
        $this->execute($command);
    }

    /**
     * Unapprove a review from its row action link when ajax is not working.
     *
     * @action admin_action_unapprove
     */
    public function onUnapprove(): void
    {
        if (glsr()->id === filter_input(\INPUT_GET, 'plugin')) {
            $postId = $this->getPostId();
            check_admin_referer("unapprove-review_{$postId}");
            $this->execute(new ToggleStatus(new Request([
                'post_id' => $postId,
                'status' => 'unapprove',
            ])));
            wp_safe_redirect(wp_get_referer());
            glsr_exit();
        }
    }

    /**
     * @action site-reviews/review/created
     */
    public function sendNotification(Review $review): void
    {
        if (defined('WP_IMPORTING')) {
            return;
        }
        if (empty(glsr_get_option('general.notifications'))) {
            return;
        }
        if (!in_array($review->status, ['pending', 'publish'])) {
            return; // skip a draft made in the wp-admin
        }
        glsr(Queue::class)->async('queue/notification', ['review_id' => $review->ID]);
    }

    protected function isEditedReview(\WP_Post $post, \WP_Post $oldPost): bool
    {
        if (glsr()->post_type !== $post->post_type) {
            return false;
        }
        if (in_array('trash', [$post->post_status, $oldPost->post_status])) {
            return false; // trashed posts cannot be edited
        }
        return true;
    }

    /**
     * Purge the cache of the reviews that were assigned to a deleted post or user.
     */
    protected function purgeAssignedReviews(string $key): void
    {
        $reviewIds = $this->assignedReviewIds[$key] ?? [];
        unset($this->assignedReviewIds[$key]);
        array_walk($reviewIds, function ($reviewId) {
            glsr(Cache::class)->delete($reviewId, 'reviews');
        });
    }
    /**
     * The term IDs of term taxonomy IDs.
     *
     * @param int[] $termTaxonomyIds
     *
     * @return int[]
     */
    protected function termIds(array $termTaxonomyIds): array
    {
        $termTaxonomyIds = Arr::uniqueInt($termTaxonomyIds);
        if (empty($termTaxonomyIds)) {
            return []; // IN () is a syntax error
        }
        $query = glsr(Query::class);
        $termIds = glsr(Database::class)->dbGetCol($query->sql("
            SELECT tt.term_id
            FROM table|term_taxonomy AS tt
            WHERE tt.taxonomy = %s
            AND tt.term_taxonomy_id IN ({$query->placeholders($termTaxonomyIds, '%d')})
        ", glsr()->taxonomy, ...$termTaxonomyIds));
        return Arr::uniqueInt($termIds);
    }
}
