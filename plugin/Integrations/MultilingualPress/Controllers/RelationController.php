<?php

namespace GeminiLabs\SiteReviews\Integrations\MultilingualPress\Controllers;

use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Commands\Review\UpdateReview;
use GeminiLabs\SiteReviews\Controllers\AbstractController;
use GeminiLabs\SiteReviews\Database\Post;
use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Defaults\AdditionalFieldsDefaults;
use GeminiLabs\SiteReviews\Defaults\StatDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\RelationSaveHelper;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\ReviewCopier;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\SettingsCopier;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\SyncState;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Review;
use Inpsyde\MultilingualPress\Framework\Http\ServerRequest;
use Inpsyde\MultilingualPress\TranslationUi\Post\RelationshipContext;

class RelationController extends AbstractController
{
    /**
     * Field keys from `AdditionalFieldsDefaults::class` should not be synced
     * automatically because we need to prevent translations with empty field
     * values from overwriting a source review containing filled field values.
     *
     * Important: executes on the source site.
     *
     * @filter multilingualpress.sync_post_meta_keys
     *
     * @filter-location \Inpsyde\MultilingualPress\TranslationUi\Post\PostRelationSaveHelper
     */
    public function filterSyncedMetaKeys(array $keys, RelationshipContext $context): array
    {
        $sourcePostId = $context->sourcePostId();
        if (!Review::isReview($sourcePostId)) {
            return $keys;
        }
        $metaKeys = [
            '_excluded', // the fields that were hidden in the review form
            '_submitted_hash', // used to prevent duplicates when importing reviews
        ];
        foreach ($metaKeys as $key) {
            if (glsr(PostMeta::class)->exists($sourcePostId, $key)) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    /**
     * @action bulk_edit_posts
     */
    public function onBulkEditReviews(array $updatedPostIds, array $data): void
    {
        if (!$this->isReviewListTable()) {
            return;
        }
        $author = Arr::get($data, 'post_author');
        $postIds = Arr::getAs('array', $data, 'post_ids');
        $userIds = Arr::getAs('array', $data, 'user_ids');
        $sourceSiteId = get_current_blog_id();
        foreach ($updatedPostIds as $sourcePostId) {
            $copier = new ReviewCopier($sourcePostId, $sourceSiteId);
            $copier->run(function ($context) use ($author, $postIds, $userIds) {
                $helper = new RelationSaveHelper($context);
                $helper->syncUpdate([
                    'assigned_posts' => $postIds,
                    'assigned_users' => $userIds,
                ], true);
                if (is_numeric($author)) {
                    $helper->syncAuthor((int) $author);
                }
            });
        }
    }

    /**
     * @action site-reviews/review/created
     */
    public function onFrontendCreated(Review $review, CreateReview $command): void
    {
        if ($this->isReviewEditor()) {
            return; // review was created on the wp_admin side
        }
        if (!$command->isFormSubmission()) {
            return; // review was created with the helper function
        }
        glsr(PostMeta::class)->set($review->ID, '_trash_the_other_posts', 1); // enable synced review deletion
        $copier = new ReviewCopier($review->ID, get_current_blog_id());
        $copier->copy();
    }

    /**
     * @action site-reviews/review/transitioned
     */
    public function onFrontendTransitioned(Review $review, string $status, string $prevStatus): void
    {
        if ($this->isReviewEditor()) {
            return; // review status was updated on the wp_admin side
        }
        if (!empty(array_diff([$status, $prevStatus], ['draft', 'pending', 'publish']))) {
            return; // reviews transition to draft when untrashed...
        }
        $copier = new ReviewCopier($review->ID, get_current_blog_id());
        $copier->run(function ($context) use ($prevStatus, $status) {
            if ($prevStatus !== get_post_status($context->remotePostId())) {
                return; // only sync the status if it was previously in sync
            }
            glsr(Post::class)->update($context->remotePostId(), ['post_status' => $status]);
        });
    }

    /**
     * @action site-reviews/review/updated
     */
    public function onFrontendUpdated(Review $review, UpdateReview $command): void
    {
        if ($this->isReviewEditor()) {
            return; // review was updated on the wp_admin side
        }
        if (!$command->isFormSubmission()) {
            return; // review was updated with the helper function
        }
        $copier = new ReviewCopier($review->ID, get_current_blog_id());
        $copier->sync();
    }

    /**
     * @action site-reviews/review/geolocated
     */
    public function onGeolocated(Review $review, array $data): void
    {
        $data = glsr(StatDefaults::class)->restrict($data);
        $copier = new ReviewCopier($review->ID, get_current_blog_id());
        $copier->run(function ($context) use ($data) {
            $helper = new RelationSaveHelper($context);
            $helper->syncGeolocation($data);
        });
    }

    /**
     * @action site-reviews/review/pinned
     */
    public function onPinned(Review $review, bool $isPinned): void
    {
        $copier = new ReviewCopier($review->ID, get_current_blog_id());
        $copier->run(function ($context) use ($isPinned) {
            $helper = new RelationSaveHelper($context);
            $helper->syncRating([
                'is_pinned' => $isPinned,
            ]);
        });
    }

    /**
     * @action site-reviews/review/responded
     */
    public function onResponded(Review $review, string $response): void
    {
        $response = glsr(Sanitizer::class)->sanitizeTextHtml($response, 'a');
        $copier = new ReviewCopier($review->ID, get_current_blog_id());
        $copier->run(function ($context) use ($response) {
            $helper = new RelationSaveHelper($context);
            $helper->syncResponse($response);
        });
    }

    /**
     * @action site-reviews/settings/updated
     */
    public function onSettingsUpdated(array $settings): void
    {
        if (is_plugin_active_for_network(glsr()->basename)) {
            $copier = new SettingsCopier(get_current_blog_id());
            $copier->sync($settings);
        }
    }

    /**
     * The Remote site is the current site when using this hook.
     *
     * @action multilingualpress.metabox_after_relate_posts
     *
     * @action-location \Inpsyde\MultilingualPress\TranslationUi\Post\MetaboxAction
     */
    public function onSyncReview(RelationshipContext $context, ServerRequest $request): void
    {
        if (glsr()->post_type !== $context->sourcePost()->post_type) {
            return;
        }
        $author = $request->bodyValue('post_author_override');
        $sourceData = Arr::consolidate($request->bodyValue(glsr()->id));
        // skip values the metabox doesn't submit
        unset($sourceData['is_approved'], $sourceData['review_id'], $sourceData['score']);
        $sourcePostIds = Arr::consolidate($request->bodyValue('post_ids'));
        $sourceUserIds = Arr::consolidate($request->bodyValue('user_ids'));
        glsr(SyncState::class)->during(function () use ($author, $context, $sourceData, $sourcePostIds, $sourceUserIds) {
            $helper = new RelationSaveHelper($context);
            $isNewReview = $helper->isNewRemoteReview(); // before syncRating() gives it a rating row
            $helper->syncRating($sourceData); // do this first in case it's a new review
            if ($isNewReview) {
                $helper->syncCustomFields();
            }
            $helper->syncAssignedPosts($sourcePostIds);
            $helper->syncAssignedUsers($sourceUserIds);
            // A user who can't edit others' reviews has no Author box
            if (is_numeric($author)) {
                $helper->syncAuthor((int) $author);
            }
        });
    }

    /**
     * @action site-reviews/review/verified
     */
    public function onVerified(Review $review): void
    {
        $timestamp = glsr(PostMeta::class)->get($review->ID, '_verified_on', 'int');
        $copier = new ReviewCopier($review->ID, get_current_blog_id());
        $copier->run(function ($context) use ($timestamp) {
            $helper = new RelationSaveHelper($context);
            $helper->syncVerified($timestamp);
        });
    }
}
