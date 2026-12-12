<?php

namespace GeminiLabs\SiteReviews\Commands\Review;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Metaboxes\ResponseMetabox;
use GeminiLabs\SiteReviews\Modules\Avatar;
use GeminiLabs\SiteReviews\Modules\Avatars\InitialsAvatar;
use GeminiLabs\SiteReviews\Modules\Html\MetaboxForm;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Review;

/**
 * A review saved from its edit screen.
 */
class UpdateReviewDetails extends AbstractCommand
{
    protected \WP_Post $oldPost;
    protected Review $review;

    public function __construct(Review $review, \WP_Post $oldPost)
    {
        $this->oldPost = $oldPost;
        $this->review = $review;
    }

    public function handle(): void
    {
        $data = $this->data();
        if (!empty($data)) {
            glsr(ReviewManager::class)->updateCustom($this->review->ID, $data); // values are sanitized here
            glsr(ReviewManager::class)->updateGeolocation($this->review->ID, $data); // queues new geolocation request if needed
            glsr(ReviewManager::class)->updateRating($this->review->ID, $data); // values are sanitized here
            $this->review->refresh();
        }
        $assignedPostIds = filter_input(\INPUT_POST, 'post_ids', \FILTER_SANITIZE_NUMBER_INT, \FILTER_FORCE_ARRAY);
        $assignedUserIds = filter_input(\INPUT_POST, 'user_ids', \FILTER_SANITIZE_NUMBER_INT, \FILTER_FORCE_ARRAY);
        glsr()->action('review/updated/post_ids', $this->review, Cast::toArray($assignedPostIds)); // trigger a recount of assigned posts
        glsr()->action('review/updated/user_ids', $this->review, Cast::toArray($assignedUserIds)); // trigger a recount of assigned users
        glsr(ResponseMetabox::class)->save($this->review);
        $this->review->refresh();
        glsr()->action('review/updated', $this->review, new UpdateReview(new Request(array_merge($data, ['review_id' => $this->review->ID]))), $this->oldPost);
        $this->pass();
    }

    protected function data(): array
    {
        $data = Helper::filterInputArray(glsr()->id);
        // skip values the metabox doesn't submit
        unset($data['is_approved'], $data['review_id'], $data['score']);
        if (Arr::get($data, 'is_editing_review')) {
            $rendered = array_keys((new MetaboxForm($this->review, ['editable' => true]))->configKeyedByName());
            $stored = array_keys($this->review->custom()->toArray());
            // save a field that isn't posted as empty
            $data = wp_parse_args($data, array_fill_keys(array_intersect($stored, $rendered), ''));
            $data['avatar'] = $this->refreshAvatar($data);
            $data['rating'] ??= '';
            $data['terms'] ??= 0;
        }
        if (Arr::getAs('bool', $data, 'is_pinned') === $this->review->is_pinned) {
            unset($data['is_pinned']);
        }
        if (Arr::getAs('bool', $data, 'is_verified') === $this->review->is_verified || !glsr()->filterBool('verification/enabled', false)) {
            unset($data['is_verified']);
        }
        return $data;
    }

    /**
     * The avatar URL with an initials avatar regenerated for a new author name.
     */
    protected function refreshAvatar(array $data): string
    {
        $avatarUrl = Cast::toString($data['avatar'] ?? '');
        $sanitizer = glsr(Sanitizer::class);
        $author = $sanitizer->sanitizeUserName(Cast::toString($data['name'] ?? ''));
        if ($author === $sanitizer->sanitizeUserName($this->review->author)) {
            return $avatarUrl;
        }
        if ('' !== $avatarUrl && !glsr(InitialsAvatar::class)->isGeneratedUrl($avatarUrl)) {
            return $avatarUrl;
        }
        $this->review->set('author', $author);
        return glsr(Avatar::class)->generateInitials($this->review);
    }
}
