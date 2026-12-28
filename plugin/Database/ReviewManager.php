<?php

namespace GeminiLabs\SiteReviews\Database;

use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Commands\Review\UpdateReview;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Defaults\CustomFieldsDefaults;
use GeminiLabs\SiteReviews\Defaults\RatingDefaults;
use GeminiLabs\SiteReviews\Defaults\UpdateReviewDefaults;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Queue;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Review;
use GeminiLabs\SiteReviews\Reviews;

class ReviewManager
{
    /**
     * Assign the review to a post.
     * Foreign indexes ensure that $postId is a valid Post ID.
     */
    public function assignPost(Review $review, int $postId): bool
    {
        if (!glsr()->can('assign_post', $postId)) {
            return false;
        }
        $data = [
            'is_published' => $this->isPublishedPost($postId),
            'post_id' => $postId,
            'rating_id' => $review->rating_id,
        ];
        if ($result = glsr(Database::class)->insert('assigned_posts', $data)) {
            glsr(Cache::class)->delete($review->ID, 'reviews');
            if (!defined('WP_IMPORTING')) {
                glsr(CountManager::class)->posts($postId);
            }
        }
        return Cast::toInt($result) > 0;
    }

    /**
     * Assign the review to a term.
     * Foreign indexes ensure that $termId is a valid Term ID.
     */
    public function assignTerm(Review $review, int $termId): bool
    {
        $data = [
            'rating_id' => $review->rating_id,
            'term_id' => $termId,
        ];
        if ($result = glsr(Database::class)->insert('assigned_terms', $data)) {
            glsr(Cache::class)->delete($review->ID, 'reviews');
            if ($review->is_approved && !defined('WP_IMPORTING')) { // only approved reviews are counted
                glsr(CountManager::class)->terms($termId);
            }
        }
        return Cast::toInt($result) > 0;
    }

    /**
     * Assign the review to a user.
     * Foreign indexes ensure that $userId is a valid User ID.
     */
    public function assignUser(Review $review, int $userId): bool
    {
        $data = [
            'rating_id' => $review->rating_id,
            'user_id' => $userId,
        ];
        if ($result = glsr(Database::class)->insert('assigned_users', $data)) {
            glsr(Cache::class)->delete($review->ID, 'reviews');
            if (!defined('WP_IMPORTING')) {
                glsr(CountManager::class)->users($userId);
            }
        }
        return Cast::toInt($result) > 0;
    }

    /**
     * @return Review|false
     */
    public function create(CreateReview $command, ?int $postId = null)
    {
        if (empty($postId)) {
            $postId = $this->createRaw($command);
        }
        if (empty($postId)) {
            return false;
        }
        $review = $this->get($postId);
        if ($review->isValid()) {
            glsr()->action('review/created', $review, $command);
            return $review->refresh();
        }
        return false;
    }

    /**
     * @return Review|false
     */
    public function createFromPost(int $postId, array $data = [])
    {
        if (!Review::isReview($postId)) {
            return false;
        }
        $command = new CreateReview(new Request($data));
        glsr()->action('review/create', $postId, $command);
        // keep the values that CreateReview::normalize() resets
        $this->updateRating($postId, Arr::restrictKeys($data, ['avatar', 'ip_address', 'is_pinned', 'is_verified', 'type']));
        return $this->create($command, $postId);
    }

    /**
     * Insert the ratings row of a review and log the row if the insert fails.
     */
    public function createRating(int $reviewId, array $values): bool
    {
        $data = glsr(RatingDefaults::class)->restrict($values);
        $data['is_approved'] = 'publish' === get_post_status($reviewId);
        $data['review_id'] = $reviewId;
        $data['score'] = max(0, Cast::toInt($values['score'] ?? 0));
        if (false !== glsr(Database::class)->insert('ratings', $data)) {
            return true;
        }
        glsr_log()->error('A review could not be created. Here are some things to try which may fix the problem:'.
            \PHP_EOL.'1. First, deactivate Site Reviews and then reactivate it (this should fix any broken database table indexes).'.
            \PHP_EOL.'2. Next, hold down the ALT key (Option key if using a Mac) and run the Migrate Plugin tool.'.
            \PHP_EOL.'3. Finally, run the "Repair Review Relations" tool.'.
            \PHP_EOL.'4. If the problem persists, please use the "Contact Support" section on the Help page.'
        );
        glsr_log()->debug($data);
        return false;
    }

    /**
     * @return int|false
     */
    public function createRaw(CreateReview $command)
    {
        $args = glsr()->args($command->toArray()); // this filters the values
        $values = [
            'comment_status' => 'closed',
            'meta_input' => $command->meta(),
            'ping_status' => 'closed',
            'post_author' => $args->author_id,
            'post_content' => $args->content,
            'post_date' => $args->date,
            'post_date_gmt' => $args->date_gmt,
            'post_modified' => $args->date,
            'post_modified_gmt' => $args->date_gmt,
            'post_name' => uniqid($args->type),
            'post_status' => $this->postStatus($command),
            'post_title' => $args->title,
            'post_type' => glsr()->post_type,
        ];
        $values = glsr()->filterArray('review/create/post_data', $values, $command);
        if ($postId = glsr(Post::class)->create($values)) {
            glsr()->action('review/create', $postId, $command);
            return $postId;
        }
        return false;
    }

    /**
     * Delete the stats rows and the stored location of a review.
     */
    public function deleteGeolocation(Review $review): void
    {
        glsr(Database::class)->delete('stats', ['rating_id' => $review->rating_id]);
        glsr(PostMeta::class)->delete($review->ID, '_geolocation');
    }

    /**
     * Delete every review's assignment to a post.
     */
    public function deletePostAssignments(int $postId): bool
    {
        $result = glsr(Database::class)->delete('assigned_posts', ['post_id' => $postId]);
        return Cast::toInt($result) > 0;
    }

    public function deleteRating(int $reviewId): bool
    {
        $result = glsr(Database::class)->delete('ratings', ['review_id' => $reviewId]);
        glsr(Cache::class)->delete($reviewId, 'reviews'); // always purge the cache
        return Cast::toInt($result) > 0;
    }

    public function deleteRevisions(int $reviewId): void
    {
        $revisionIds = glsr(Query::class)->revisionIds((int) $reviewId);
        foreach ($revisionIds as $revisionId) {
            wp_delete_post_revision($revisionId);
        }
    }

    /**
     * Delete every review's assignment to a user.
     */
    public function deleteUserAssignments(int $userId): bool
    {
        $result = glsr(Database::class)->delete('assigned_users', ['user_id' => $userId]);
        return Cast::toInt($result) > 0;
    }

    /**
     * @return Review|false
     */
    public function duplicate(int $reviewId)
    {
        if (!Review::isReview($reviewId)) {
            return false;
        }
        $review = glsr_get_review($reviewId);
        if (!$review->isValid()) {
            return false;
        }
        $data = $review->toArray(['form']); // exclude the form (copied with the meta)
        $data['author_id'] = get_current_user_id();
        $data['is_approved'] = $data['is_approved'] && glsr()->can('publish_posts');
        if (empty($data['terms'])) {
            // remove the key so "accepted" doesn't reject false
            unset($data['terms']);
        }
        if (!$duplicate = glsr_create_review($data)) {
            glsr_log()->warning("Unable to duplicate review [{$reviewId}]");
            return false;
        }
        foreach ($review->meta() as $key => $value) {
            if (!str_starts_with($key, '_submitted')) {
                glsr(PostMeta::class)->set($duplicate->ID, $key, $value);
            }
        }
        glsr(PostMeta::class)->set($duplicate->ID, '_duplicated_from', $review->ID);
        return $duplicate;
    }

    public function get(int $reviewId, bool $bypassCache = false): Review
    {
        return glsr(Query::class)->review($reviewId, $bypassCache);
    }

    public function isPublishedPost(int $postId): bool
    {
        $isPublished = 'publish' === get_post_status($postId);
        return glsr()->filterBool('post/is-published', $isPublished, $postId);
    }

    public function reviews(array $args = []): Reviews
    {
        $args = (new PaginationArgs($args))->toArray();
        $results = glsr(Query::class)->reviews($args);
        $total = $this->total($args, $results);
        $reviews = new Reviews($results, $total, $args);
        glsr()->action('get/reviews', $reviews, $args);
        return $reviews;
    }

    public function total(array $args = [], array $reviews = []): int
    {
        return glsr(Query::class)->totalReviews($args, $reviews);
    }

    public function unassignPost(Review $review, int $postId): bool
    {
        if (!glsr()->can('unassign_post', $postId)) {
            return false;
        }
        $where = [
            'post_id' => $postId,
            'rating_id' => $review->rating_id,
        ];
        if ($result = glsr(Database::class)->delete('assigned_posts', $where)) {
            glsr(Cache::class)->delete($review->ID, 'reviews');
            glsr(CountManager::class)->posts($postId);
        }
        return Cast::toInt($result) > 0;
    }

    public function unassignTerm(Review $review, int $termId): bool
    {
        $where = [
            'rating_id' => $review->rating_id,
            'term_id' => $termId,
        ];
        if ($result = glsr(Database::class)->delete('assigned_terms', $where)) {
            glsr(Cache::class)->delete($review->ID, 'reviews');
            if ($review->is_approved) { // only approved reviews are counted
                glsr(CountManager::class)->terms($termId);
            }
        }
        return Cast::toInt($result) > 0;
    }

    public function unassignUser(Review $review, int $userId): bool
    {
        $where = [
            'rating_id' => $review->rating_id,
            'user_id' => $userId,
        ];
        if ($result = glsr(Database::class)->delete('assigned_users', $where)) {
            glsr(Cache::class)->delete($review->ID, 'reviews');
            glsr(CountManager::class)->users($userId);
        }
        return Cast::toInt($result) > 0;
    }

    /**
     * @return Review|false
     */
    public function update(UpdateReview $command)
    {
        $reviewId = $command->reviewId();
        $data = $command->toArray();
        $oldPost = get_post($reviewId);
        if (-1 === $this->updateRating($reviewId, $data)) {
            glsr_log('update rating failed');
            return false;
        }
        if (-1 === $this->updateReview($reviewId, $data)) {
            glsr_log('update review failed');
            return false;
        }
        $this->updateCustom($reviewId, $data);
        $this->updateResponse($reviewId, $data);
        $review = $this->get($reviewId);
        if (isset($data['assigned_posts'])) {
            $assignedPosts = glsr(Sanitizer::class)->sanitizePostIds($data['assigned_posts']);
            glsr()->action('review/updated/post_ids', $review, $assignedPosts); // triggers a recount of assigned posts
        }
        if (isset($data['assigned_terms'])) {
            $assignedTerms = glsr(Sanitizer::class)->sanitizeTermIds($data['assigned_terms']);
            glsr(Post::class)->relate($reviewId, $assignedTerms); // triggers a recount of assigned_terms
        }
        if (isset($data['assigned_users'])) {
            $assignedUsers = glsr(Sanitizer::class)->sanitizeUserIds($data['assigned_users']);
            glsr()->action('review/updated/user_ids', $review, $assignedUsers); // triggers a recount of assigned users
        }
        $review->refresh();
        glsr()->action('review/updated', $review, $command, $oldPost);
        return $review;
    }

    public function updateApproval(int $reviewId, bool $isApproved): bool
    {
        $result = glsr(Database::class)->update('ratings',
            ['is_approved' => (int) $isApproved],
            ['review_id' => $reviewId]
        );
        return Cast::toInt($result) > 0;
    }

    public function updateAssignedPost(int $postId): bool
    {
        $result = glsr(Database::class)->update('assigned_posts',
            ['is_published' => $this->isPublishedPost($postId)],
            ['post_id' => Cast::toInt($postId)]
        );
        return Cast::toInt($result) > 0;
    }

    public function updateCustom(int $reviewId, array $values = []): void
    {
        $data = glsr(CustomFieldsDefaults::class)->merge($values);
        $data = Arr::prefixKeys($data, 'custom_');
        foreach ($data as $metaKey => $metaValue) {
            glsr(PostMeta::class)->setPrefixed($reviewId, $metaKey, $metaValue);
        }
    }

    public function updateGeolocation(int $reviewId, array $values = []): void
    {
        if (!array_key_exists('ip_address', $values)) {
            return;
        }
        $review = $this->get($reviewId);
        if ($review->ip_address === $values['ip_address']) {
            return;
        }
        $this->deleteGeolocation($review);
        glsr()->action('cache/flush', "review_{$review->ID}_geolocated", $review);
        if (!glsr_get_option('reviews.geolocation', false, 'bool')) {
            return;
        }
        if (empty($values['ip_address']) || Helper::isLocalIpAddress($values['ip_address'])) {
            return;
        }
        glsr(Queue::class)->once(time(), 'queue/geolocation', ['review_id' => $review->ID], true);
    }

    public function updateRating(int $reviewId, array $values = []): int
    {
        $review = $this->get($reviewId);
        glsr(Cache::class)->delete($reviewId, 'reviews');
        $sanitized = glsr(RatingDefaults::class)->restrict($values);
        $data = array_intersect_key($sanitized, $values);
        if (empty($data)) {
            return 0;
        }
        $result = glsr(Database::class)->update('ratings', $data, [
            'review_id' => $reviewId,
        ]);
        if (false === $result) {
            return -1;
        }
        $rating = $data['rating'] ?? '';
        if (is_numeric($rating) && $review->rating !== $data['rating']) {
            glsr(CountManager::class)->recalculate();
        }
        return Cast::toInt($result);
    }

    public function updateResponse(int $reviewId, array $values): int
    {
        if (!array_key_exists('response', $values)) {
            return 0;
        }
        $response = Arr::getAs('string', $values, 'response');
        $response = str_replace("\r\n", "\n", $response); // count a line break as one character
        $response = mb_substr($response, 0, Limits::FIELD_TEXTAREA, 'UTF-8');
        $response = glsr(Sanitizer::class)->sanitizeTextHtml($response, 'a');
        $review = glsr_get_review($reviewId);
        if (empty($response) && empty($review->response)) {
            return 0;
        }
        $responder = Arr::getAs('int', $values, 'response_by');
        if ($responder < 1) {
            $responder = get_current_user_id();
        }
        glsr(PostMeta::class)->set($review->ID, '_response', $response);
        // do this before adding the response_by meta!
        glsr()->action('review/responded', $review, $response);
        glsr(PostMeta::class)->set($review->ID, '_response_by', $responder);
        glsr(Cache::class)->delete($review->ID, 'reviews');
        return 1;
    }

    public function updateReview(int $reviewId, array $values = []): int
    {
        if (glsr()->post_type !== get_post_type($reviewId)) {
            glsr_log()->error("Review update failed: Post ID [{$reviewId}] is not a review.");
            return -1;
        }
        glsr(Cache::class)->delete($reviewId, 'reviews');
        $sanitized = glsr(UpdateReviewDefaults::class)->restrict($values);
        $data = array_filter([
            'post_author' => $sanitized['author_id'],
            'post_content' => $sanitized['content'],
            'post_date' => $sanitized['date'],
            'post_date_gmt' => $sanitized['date_gmt'],
            'post_status' => $sanitized['status'],
            'post_title' => $sanitized['title'],
        ]);
        if (empty($data)) {
            return 0;
        }
        if (!glsr(Post::class)->update($reviewId, $data)) {
            return -1; // errored
        }
        return $reviewId;
    }

    protected function postStatus(CreateReview $command): string
    {
        $isApproved = $command->is_approved;
        $isFormSubmission = !defined('WP_IMPORTING') && $command->isFormSubmission();
        if ($isFormSubmission) {
            $requireApproval = glsr(OptionManager::class)->getBool('settings.general.require.approval');
            $requireApprovalForRating = glsr(OptionManager::class)->getInt('settings.general.require.approval_for', 5);
            $isApproved = !$requireApproval || $command->rating > $requireApprovalForRating;
        }
        return !$isApproved || $command->isBlacklisted()
            ? 'pending'
            : 'publish';
    }
}
