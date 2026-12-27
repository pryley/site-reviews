<?php

namespace GeminiLabs\SiteReviews\Hooks;

use GeminiLabs\SiteReviews\Controllers\ReviewController;

class ReviewHooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(ReviewController::class, [
            ['filterPostsToCacheReviews', 'the_posts'],
            ['filterReviewExcerpt', 'get_the_excerpt', 9, 2], // before wp_trim_excerpt at 10
            ['filterReviewPostData', 'wp_insert_post_data', 10, 2],
            ['filterReviewText', 'wp_insert_post_data', \PHP_INT_MIN, 3], // run first
            ['filterReviewTemplate', 'site-reviews/rendered/template/review', 10, 2],
            ['filterSqlClauseOperator', 'site-reviews/query/sql/clause/operator', 1],
            ['filterTemplateTags', 'site-reviews/review/build/after', 10, 3],
            ['onAfterChangeAssignedTerms', 'set_object_terms', 10, 6],
            ['onAfterChangeStatus', 'transition_post_status', 10, 3],
            ['onAfterRemoveAssignedTerms', 'deleted_term_relationships', 10, 3],
            ['onApprove', 'admin_action_approve'], // non-ajax fallback
            ['onBeforeDeletePost', 'before_delete_post', 10, 2],
            ['onBeforeDeleteUser', 'delete_user'],
            ['onChangeAssignedPosts', 'site-reviews/review/updated/post_ids', 10, 2],
            ['onChangeAssignedUsers', 'site-reviews/review/updated/user_ids', 10, 2],
            ['onCreatedReview', 'site-reviews/review/created', 10, 2],
            ['onCreateReview', 'site-reviews/review/create', 10, 2],
            ['onDeletePost', 'deleted_post', 10, 2],
            ['onDeleteUser', 'deleted_user'],
            ['onEditReview', 'post_updated', 10, 3],
            ['onUnapprove', 'admin_action_unapprove'], // non-ajax fallback
            ['sendNotification', 'site-reviews/review/created', 50],
        ]);
    }
}
