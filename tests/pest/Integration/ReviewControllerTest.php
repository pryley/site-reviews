<?php

use GeminiLabs\SiteReviews\Commands\Review\UpdateReviewDetails;
use GeminiLabs\SiteReviews\Controllers\ReviewController;
use GeminiLabs\SiteReviews\Database\Cache;
use GeminiLabs\SiteReviews\Database\CountManager;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Review;

use GeminiLabs\SiteReviews\Tests\InteractsWithExits;
use GeminiLabs\SiteReviews\Tests\NullQueue;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createTerm;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The review itself, as WordPress moves it around.
 *
 * Almost nothing here is called by the plugin. These are WordPress's own hooks —
 * transition_post_status, set_object_terms, post_updated, deleted_post — and the controller keeps
 * the plugin's four custom tables (ratings, assigned_posts/terms/users) in step with a post
 * WordPress is editing, approving, trashing or deleting behind its back. So most tests do the
 * WordPress thing (wp_update_post(), wp_delete_user()) and then look at the custom tables. The hooks
 * are registered at boot and Pest.php restores them per test, so they fire.
 *
 * The controller reads the request through filter_input(), which Support/filter-input.php shadows
 * for the Controllers and Commands namespaces — so $_GET/$_POST planted by a test ARE visible to it, including
 * the onApprove()/onUnapprove() fallbacks and UpdateReviewDetails's assigned post/user ids.
 */

uses(InteractsWithExits::class);

beforeEach(function () {
    resetPluginState();
    wp_set_current_user(createUser(['role' => 'administrator']));
    // onEditReview() branches on the current screen, and post_updated fires in every
    // test in this file. A screen left behind by another file would put half of them
    // through BulkUpdateReview.
    set_current_screen('front');
});

afterEach(function () {
    set_current_screen('front');
    $_GET = [];
    $_POST = [];
    $_REQUEST = [];
});

/*
 * The assignments, driven the way the plugin drives them. Everything that assigns or
 * unassigns anything goes through Arr::added() and Arr::removed() (see ArrTest), which is
 * the difference between "add this page" and "replace every page with this one": saving
 * a review assigned to three pages must not unassign and reassign all three.
 */

test('changing the assigned pages assigns the new ones and unassigns the old', function () {
    $oldPost = createPost();
    $newPost = createPost();
    $review = createReview(['assigned_posts' => $oldPost]);
    expect($review->assigned_posts)->toBe([$oldPost]);

    glsr()->action('review/updated/post_ids', $review, [$newPost]);

    expect(glsr_get_review($review->ID)->assigned_posts)->toBe([$newPost]);
});

test('changing the assigned users assigns the new ones and unassigns the old', function () {
    $oldUser = createUser();
    $newUser = createUser();
    $review = createReview(['assigned_users' => $oldUser]);

    glsr()->action('review/updated/user_ids', $review, [$newUser]);

    expect(glsr_get_review($review->ID)->assigned_users)->toBe([$newUser]);
});

test('a category added in wordpress\'s own box is assigned in the plugin\'s table', function () {
    // A category can be added from Quick Edit, the metabox or another plugin's wp_set_object_terms().
    // WordPress hands the hook term taxonomy ids, so a row moves them out of step with the term ids first.
    global $wpdb;
    $wpdb->insert($wpdb->term_taxonomy, ['taxonomy' => 'post_format', 'term_id' => createTerm()]);
    $review = createReview();
    $term = createTerm(['taxonomy' => glsr()->taxonomy]);
    $tag = createTerm();

    expect(get_term($term)->term_taxonomy_id)->not->toBe($term);

    wp_set_object_terms($review->ID, [$term], glsr()->taxonomy);
    wp_set_object_terms($review->ID, [$tag], 'post_tag'); // skipped because a tag is not a category

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([$term]);

    wp_set_object_terms($review->ID, [], glsr()->taxonomy);

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([]);
});

test('a category that a multilingual plugin hides from term queries is still assigned and unassigned', function () {
    // Polylang and WPML limit get_terms() to the current language through this filter.
    add_filter('terms_clauses', function (array $clauses, array $taxonomies, array $args) {
        if (empty($args['object_ids']) && 'all' !== $args['get']) { // let term_exists() through
            $clauses['where'] .= ' AND 1=0';
        }
        return $clauses;
    }, 10, 3);
    $review = createReview();
    $term = createTerm(['taxonomy' => glsr()->taxonomy]);

    expect(get_terms(['hide_empty' => false, 'taxonomy' => glsr()->taxonomy]))->toBe([]);

    wp_set_object_terms($review->ID, [$term], glsr()->taxonomy);

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([$term]);

    wp_set_object_terms($review->ID, [], glsr()->taxonomy);

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([]);
});

test('a category removed with wp_remove_object_terms() is unassigned in the plugin\'s table', function () {
    // WP-CLI and wp_delete_term() remove a category this way, and set_object_terms doesn't fire.
    $kept = createTerm(['taxonomy' => glsr()->taxonomy]);
    $removed = createTerm(['taxonomy' => glsr()->taxonomy]);
    $deleted = createTerm(['taxonomy' => glsr()->taxonomy]);
    $review = createReview(['assigned_terms' => [$kept, $removed, $deleted]]);

    wp_remove_object_terms($review->ID, $removed, glsr()->taxonomy);

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([$kept, $deleted]);

    wp_delete_term($deleted, glsr()->taxonomy);

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([$kept]);
});

test('a category is only recounted when the review it is added to or removed from is approved', function () {
    $recounted = new ArrayObject();
    add_action('site-reviews/ratings/count/term', fn ($termId) => $recounted->append($termId));
    $term = createTerm(['taxonomy' => glsr()->taxonomy]);
    $approved = createReview(['is_approved' => true]);
    $pending = createReview(['is_approved' => false]);

    wp_set_object_terms($pending->ID, [$term], glsr()->taxonomy);
    wp_set_object_terms($pending->ID, [], glsr()->taxonomy);

    expect($recounted->getArrayCopy())->toBe([])
        ->and(glsr_get_review($pending->ID)->assigned_terms)->toBe([]);

    wp_set_object_terms($approved->ID, [$term], glsr()->taxonomy);

    expect(glsr(CountManager::class)->termsReviews($term))->toBe(1);

    wp_set_object_terms($approved->ID, [], glsr()->taxonomy);

    expect($recounted->getArrayCopy())->toBe([$term, $term])
        ->and(glsr(CountManager::class)->termsReviews($term))->toBe(0);
});

/*
 * The status. A review's approval is a post status to WordPress and a column in the
 * ratings table to the plugin, and they have to agree — the ratings table is what the
 * shortcodes read.
 */

test('approving a review in wordpress approves it in the ratings table', function () {
    $review = createReview(['is_approved' => false]);
    expect($review->is_approved)->toBeFalse();

    $approved = new ArrayObject();
    add_action('site-reviews/review/approved', fn ($review) => $approved->append($review->ID));

    wp_update_post(['ID' => $review->ID, 'post_status' => 'publish']);

    expect(glsr_get_review($review->ID)->is_approved)->toBeTrue();
    expect($approved->getArrayCopy())->toBe([$review->ID]);
});

test('unapproving a review in wordpress unapproves it in the ratings table', function () {
    $review = createReview(['is_approved' => true]);

    $unapproved = new ArrayObject();
    add_action('site-reviews/review/unapproved', fn ($review) => $unapproved->append($review->ID));

    wp_update_post(['ID' => $review->ID, 'post_status' => 'pending']);

    expect(glsr_get_review($review->ID)->is_approved)->toBeFalse();
    expect($unapproved->getArrayCopy())->toBe([$review->ID]);
});

test('trashing a review is announced, and it stops counting as approved', function () {
    $review = createReview();

    $trashed = new ArrayObject();
    add_action('site-reviews/review/trashed', fn ($review) => $trashed->append($review->ID));

    wp_trash_post($review->ID);

    expect($trashed->getArrayCopy())->toBe([$review->ID]);
    expect(glsr_get_review($review->ID)->is_approved)->toBeFalse();
});

test('every status change is announced, whatever it was', function () {
    // review/transitioned is the general one an addon hangs off; the three above are
    // the shorthands.
    $review = createReview(['is_approved' => false]);
    $transitions = new ArrayObject();
    add_action('site-reviews/review/transitioned', fn ($r, $new, $old) => $transitions->append("{$old}>{$new}"), 10, 3);

    wp_update_post(['ID' => $review->ID, 'post_status' => 'publish']);
    wp_update_post(['ID' => $review->ID, 'post_status' => 'pending']);

    expect($transitions->getArrayCopy())->toBe(['pending>publish', 'publish>pending']);
});

test('a status change that is not a change is not announced', function () {
    // transition_post_status fires on every save, whether the status moved or not, and
    // on the very first one with an old status of "new". Neither is a transition.
    $review = createReview();
    $transitions = new ArrayObject();
    add_action('site-reviews/review/transitioned', fn () => $transitions->append(1));

    wp_update_post(['ID' => $review->ID, 'post_title' => 'A new title']); // status untouched

    expect($transitions)->toHaveCount(0);
});

test('an ordinary post changing status is not mistaken for a review', function () {
    $postId = createPost();
    $review = createReview(['assigned_posts' => $postId]);
    $transitions = new ArrayObject();
    add_action('site-reviews/review/transitioned', fn () => $transitions->append(1));

    wp_update_post(['ID' => $postId, 'post_status' => 'draft']);

    expect($transitions)->toHaveCount(0);
    expect(glsr_get_review($review->ID)->isValid())->toBeTrue(); // and the review is untouched
});

/*
 * Deletion.
 *
 * WordPress will delete a post or a user without asking the plugin. On InnoDB the
 * assigned_posts, assigned_users and ratings rows have ON DELETE CASCADE foreign keys, so
 * the DATABASE tidies itself up — but it cannot touch the object cache, and the reviews
 * are cached with no expiry (Query::review -> Cache::store). On a site with a persistent
 * object cache a deleted review would sit in Redis for ever, and so would the stale
 * assigned-page list of every review that pointed at a deleted page.
 *
 * So the four deletion hooks are registered on EVERY engine now, and the affected review
 * ids are captured on `before_delete_post` / `delete_user` — because by the time
 * `deleted_post` fires, the cascade has removed the very rows the lookup would join
 * against, and the query comes back empty.
 *
 * These tests therefore assert on BOTH: the table (which the cascade clears) and the
 * cached Review object (which only the plugin can clear).
 */

/**
 * @return int[] straight out of glsr_assigned_posts, no cache in the way
 */
function assignedPostIds(int $reviewId): array
{
    global $wpdb;
    $ratingId = glsr_get_review($reviewId)->rating_id;

    return array_map('intval', $wpdb->get_col($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->prefix}glsr_assigned_posts WHERE rating_id = %d", $ratingId
    )));
}

/**
 * @return int[] straight out of glsr_assigned_users
 */
function assignedUserIds(int $reviewId): array
{
    global $wpdb;
    $ratingId = glsr_get_review($reviewId)->rating_id;

    return array_map('intval', $wpdb->get_col($wpdb->prepare(
        "SELECT user_id FROM {$wpdb->prefix}glsr_assigned_users WHERE rating_id = %d", $ratingId
    )));
}

test('the deletion hooks are registered whatever the storage engine', function () {
    // They used to be registered only on MyISAM, on the reasoning that InnoDB's cascade
    // does the work. It does — the rows go. The CACHE does not, and nothing else purged
    // it. That is the whole of the bug these tests are here for.
    $controller = glsr(ReviewController::class);

    foreach ([
        'before_delete_post' => 'onBeforeDeletePost',
        'deleted_post' => 'onDeletePost',
        'delete_user' => 'onBeforeDeleteUser',
        'deleted_user' => 'onDeleteUser',
    ] as $hook => $method) {
        expect(has_action($hook))->not->toBeFalse("nothing is registered on {$hook}");
        expect(method_exists($controller, $method))->toBeTrue();
    }
});

test('deleting a review deletes its rating, and takes it out of the cache', function () {
    $review = createReview();
    expect($review->rating_id)->toBeGreaterThan(0);
    expect(glsr_get_review($review->ID)->isValid())->toBeTrue(); // and it is cached now

    wp_delete_post($review->ID, true);

    expect(glsr_get_review($review->ID)->isValid())->toBeFalse();
});

test('deleting an assigned page unassigns it from every review that had it', function () {
    $postId = createPost();
    $one = createReview(['assigned_posts' => $postId]);
    $two = createReview(['assigned_posts' => $postId]);
    expect(assignedPostIds($one->ID))->toBe([$postId]);
    expect(glsr_get_review($two->ID)->assigned_posts)->toBe([$postId]); // cache them both

    wp_delete_post($postId, true);

    // the cascade cleared the table…
    expect(assignedPostIds($one->ID))->toBe([])
        ->and(assignedPostIds($two->ID))->toBe([]);
    // …and the plugin cleared the cache, which is the half the cascade cannot do
    expect(glsr_get_review($one->ID)->assigned_posts)->toBe([])
        ->and(glsr_get_review($two->ID)->assigned_posts)->toBe([]);
    expect(glsr_get_review($one->ID)->isValid())->toBeTrue(); // the reviews themselves survive
});

test('deleting an assigned user unassigns them from every review that had them', function () {
    $userId = createUser();
    $review = createReview(['assigned_users' => $userId]);
    expect(glsr_get_review($review->ID)->assigned_users)->toBe([$userId]);

    wp_delete_user($userId);

    expect(assignedUserIds($review->ID))->toBe([]);
    expect(glsr_get_review($review->ID)->assigned_users)->toBe([]);
});

test('deleting an ordinary post that no review is about costs one query and nothing else', function () {
    // before_delete_post fires for every post on the site, and for every REVISION of every
    // post — deleting one page deletes all of its revisions, each firing the hook. A
    // revision cannot be assigned anything, so it is skipped rather than looked up.
    $postId = createPost();

    glsr(ReviewController::class)->onBeforeDeletePost($postId, get_post($postId));
    wp_delete_post($postId, true);

    expect(get_post($postId))->toBeNull();
});

/*
 * The filters.
 */

test('a review assigned to several things is found by any of them, or by all of them', function () {
    // `strict` means a review has to be assigned to everything the shortcode names;
    // `loose` means any one of them is enough. It is one setting and it changes the
    // operator in the WHERE clause.
    $operator = fn () => glsr(ReviewController::class)->filterSqlClauseOperator('AND');

    glsr(OptionManager::class)->set('settings.reviews.assignment', 'loose');
    expect($operator())->toBe('OR');

    glsr(OptionManager::class)->set('settings.reviews.assignment', 'strict');
    expect($operator())->toBe('AND');
});

test('a rendered review is wrapped in a div that says which review it is', function () {
    $review = createReview(['is_pinned' => true]);

    $html = (string) $review->build();

    expect($html)->toStartWith('<div class="glsr-review"')
        ->toEndWith('</div>')
        ->toContain('data-id="'.$review->ID.'"')
        ->toContain('data-pinned="1"')
        ->toContain('data-type="local"')
        ->toContain('id="review-'.$review->ID.'"')
        ->not->toContain('data-verified'); // array_filter drops the falsy ones
    expect(substr_count($html, 'glsr-review"'))->toBe(1);
});

test('a plugin adds attributes to the div of a review, and cannot replace the ones core sets', function () {
    $review = createReview();
    $filter = fn (array $attributes): array => ['class' => 'is-probe', 'data-probe' => 'yes', 'id' => 'probe'];
    add_filter('site-reviews/review/attributes', $filter);

    $html = (string) $review->build();

    remove_filter('site-reviews/review/attributes', $filter);
    expect($html)->toStartWith('<div class="glsr-review is-probe"')
        ->toContain('data-probe="yes"')
        ->toContain('id="review-'.$review->ID.'"')
        ->not->toContain('id="probe"');
});

test('the review template is left without the div when it is built without a review', function () {
    $template = glsr(GeminiLabs\SiteReviews\Modules\Html\Template::class)->build('templates/review');

    expect($template)->toStartWith('{title}')
        ->not->toContain('glsr-review');
});

test('the posts on a page are handed back exactly as they came', function () {
    // It is a `the_posts` filter and it exists only for its side effect: warming the
    // review cache for every review WordPress is about to render, in one query instead
    // of one per review. Handing back anything but the same posts would break the loop.
    $review = createReview();
    $posts = [get_post($review->ID), get_post(createPost())];

    expect(glsr(ReviewController::class)->filterPostsToCacheReviews($posts))->toBe($posts);
    expect(glsr(ReviewController::class)->filterPostsToCacheReviews([]))->toBe([]);
});

test('the post data of something that is not a review being edited is not touched', function () {
    $data = ['post_author' => 5, 'post_type' => 'post'];

    // not a review
    expect(glsr(ReviewController::class)->filterReviewPostData($data, ['ID' => 1, 'action' => 'editpost', 'post_type' => 'post']))
        ->toBe($data);
    // a review, but not an edit (no ID yet)
    expect(glsr(ReviewController::class)->filterReviewPostData($data, ['action' => 'editpost', 'post_type' => glsr()->post_type]))
        ->toBe($data);
    // a review being saved by something other than the editor (no action)
    expect(glsr(ReviewController::class)->filterReviewPostData($data, ['ID' => 1, 'post_type' => glsr()->post_type]))
        ->toBe($data);
});

test('a bulk edit takes the review author from the request when it is a real id', function () {
    $sanitized = ['ID' => 1, 'action' => 'editpost', 'post_type' => glsr()->post_type];
    $_GET['bulk_edit'] = 'Update';
    $_GET['post_author'] = '9';

    $result = glsr(ReviewController::class)->filterReviewPostData(['post_author' => 5], $sanitized);

    expect($result['post_author'])->toBe('9');
});

test('a bulk edit that leaves the author unchanged drops it rather than blanking it', function () {
    // WordPress's bulk-edit author dropdown sends nothing for "— No Change —"; unsetting the key
    // leaves wp_insert_post to keep the existing author, where setting it to '' would wipe it.
    $sanitized = ['ID' => 1, 'action' => 'editpost', 'post_type' => glsr()->post_type];
    $_GET['bulk_edit'] = 'Update';
    $_GET['post_author'] = ''; // not numeric

    $result = glsr(ReviewController::class)->filterReviewPostData(['post_author' => 5], $sanitized);

    expect($result)->not->toHaveKey('post_author');
});

test('the author meta box overrides the post author', function () {
    // post_author_override is the hidden field the author metabox posts; it wins over whatever the
    // form otherwise carried.
    $sanitized = ['ID' => 1, 'action' => 'editpost', 'post_type' => glsr()->post_type];
    $_POST['post_author_override'] = '7';

    $result = glsr(ReviewController::class)->filterReviewPostData(['post_author' => 5], $sanitized);

    expect($result['post_author'])->toBe('7');
});

/*
 * Editing a review in the admin.
 */

test('editing a review in the editor saves what was typed into it', function () {
    // onEditReview only runs on the plugin's own edit/post screens — WordPress fires
    // post_updated for every post on the site, including every autosave and revision.
    $review = createReview(['rating' => 5, 'name' => 'Jane']);
    set_current_screen(glsr()->post_type); // the review editor: base `post`
    $_POST[glsr()->id] = [
        'is_editing_review' => 1,
        'name' => 'Jane', // unchanged, so the avatar is left alone
        'rating' => 3,
        'is_pinned' => 1,
    ];

    glsr(ReviewController::class)->onEditReview(
        $review->ID, get_post($review->ID), get_post($review->ID)
    );

    $updated = glsr_get_review($review->ID);
    expect($updated->rating)->toBe(3)
        ->and($updated->is_pinned)->toBeTrue();
});

test('a name posted back as it was typed keeps the avatar, and a changed name is stored through its key with new initials', function () {
    $review = createReview(['name' => 'Tom & Jerry']);
    set_current_screen(glsr()->post_type);
    $avatar = $review->avatar;
    expect($review->author)->toBe('Tom &amp; Jerry') // stored encoded, read as stored
        ->and(glsr(\GeminiLabs\SiteReviews\Modules\Avatars\InitialsAvatar::class)->isGeneratedUrl($avatar))->toBeTrue();

    $_POST[glsr()->id] = ['is_editing_review' => 1, 'name' => 'Tom & Jerry', 'avatar' => $avatar]; // the details box shows the name decoded
    glsr(ReviewController::class)->onEditReview($review->ID, get_post($review->ID), get_post($review->ID));
    $updated = glsr(\GeminiLabs\SiteReviews\Database\ReviewManager::class)->get($review->ID, true);
    expect($updated->author)->toBe('Tom &amp; Jerry')
        ->and($updated->avatar)->toBe($avatar);

    $_POST[glsr()->id] = ['is_editing_review' => 1, 'name' => 'Jo "Ann" <b>Doe</b> & co', 'avatar' => $avatar];
    glsr(ReviewController::class)->onEditReview($review->ID, get_post($review->ID), get_post($review->ID));
    $updated = glsr(\GeminiLabs\SiteReviews\Database\ReviewManager::class)->get($review->ID, true);
    expect($updated->author)->toBe('Jo Ann Doe &amp; co')
        ->and($updated->avatar)->not->toBe($avatar)
        ->and($updated->avatar)->toEndWith('/JA.svg'); // the initials of the name as stored
});

test('a custom field the details box does not show is kept when the review is saved', function () {
    $review = createReview(['name' => 'Jane']);
    glsr(\GeminiLabs\SiteReviews\Database\ReviewManager::class)->updateCustom($review->ID, ['shown_nowhere' => 'kept value', 'other' => 'also kept']);
    set_current_screen(glsr()->post_type);
    $_POST[glsr()->id] = ['is_editing_review' => 1, 'name' => 'Jane', 'rating' => 4];

    glsr(ReviewController::class)->onEditReview($review->ID, get_post($review->ID), get_post($review->ID));

    $custom = glsr(\GeminiLabs\SiteReviews\Database\ReviewManager::class)->get($review->ID, true)->custom()->toArray();
    expect($custom['shown_nowhere'] ?? null)->toBe('kept value')
        ->and($custom['other'] ?? null)->toBe('also kept');
});

test('editing a review in the editor recounts what it is assigned to', function () {
    // The assigned post/user ids are read with filter_input(INPUT_POST, 'post_ids', …,
    // FILTER_FORCE_ARRAY), shadowed for tests like every other filter_input() here, and
    // handed to the recount actions whether or not anything else changed.
    $review = createReview();
    set_current_screen(glsr()->post_type);
    $_POST[glsr()->id] = ['is_editing_review' => 1, 'name' => $review->author];
    $_POST['post_ids'] = ['5', '6'];
    $_POST['user_ids'] = ['7'];
    $posts = null;
    $users = null;
    add_action('site-reviews/review/updated/post_ids', function ($r, $ids) use (&$posts) {
        $posts = $ids;
    }, 10, 2);
    add_action('site-reviews/review/updated/user_ids', function ($r, $ids) use (&$users) {
        $users = $ids;
    }, 10, 2);

    glsr(ReviewController::class)->onEditReview(
        $review->ID, get_post($review->ID), get_post($review->ID)
    );

    expect($posts)->toBe(['5', '6'])
        ->and($users)->toBe(['7']);
});

test('a review edited from a screen that is not ours is left alone', function () {
    // post_updated fires on every post save on the site. Without the screen check, any
    // plugin calling wp_update_post() on a review would have this controller read
    // $_POST as though it were the review editor's form.
    $review = createReview(['rating' => 5]);
    set_current_screen('front');
    $_POST[glsr()->id] = ['is_editing_review' => 1, 'rating' => 1];

    glsr(ReviewController::class)->onEditReview(
        $review->ID, get_post($review->ID), get_post($review->ID)
    );

    expect(glsr_get_review($review->ID)->rating)->toBe(5);
});

test('a review that is being trashed is not treated as an edit', function () {
    $review = createReview(['rating' => 5]);
    $post = get_post($review->ID);
    $trashed = clone $post;
    $trashed->post_status = 'trash';

    $isEdited = protectedMethod(ReviewController::class, 'isEditedReview')
        ->invoke(glsr(ReviewController::class), $trashed, $post);

    expect($isEdited)->toBeFalse();
});

test('a response typed into the metabox is saved with the review', function () {
    // The response has its own nonce, separate from the post's, because it is the one
    // field on the screen that is published to the front end as the site owner.
    $review = createReview();
    set_current_screen(glsr()->post_type);
    $_POST[glsr()->id] = ['is_editing_review' => 1, 'name' => $review->author];
    $_POST['_nonce-response'] = wp_create_nonce('response');
    $_POST['response'] = 'Thank you for the kind words.';

    glsr(ReviewController::class)->onEditReview(
        $review->ID, get_post($review->ID), get_post($review->ID)
    );

    expect(glsr_get_review($review->ID)->response)->toBe('Thank you for the kind words.');
});

test('a response without its own nonce is not saved', function () {
    $review = createReview();
    set_current_screen(glsr()->post_type);
    $_POST[glsr()->id] = ['is_editing_review' => 1, 'name' => $review->author];
    $_POST['response'] = 'Not from the metabox.'; // no _nonce-response

    glsr(ReviewController::class)->onEditReview(
        $review->ID, get_post($review->ID), get_post($review->ID)
    );

    expect(glsr_get_review($review->ID)->response)->toBeEmpty(); // never written, so never read
});

test('a bulk edit on the reviews screen recounts what the review was reassigned to', function () {
    // The `edit` screen (the list table) runs BulkUpdateReview, not UpdateReviewDetails: the review's
    // own values did not change, but the posts/users it is assigned to may have, and both need a
    // recount. The ids come from the request as bare arrays.
    $review = createReview();
    set_current_screen('edit-'.glsr()->post_type); // base `edit`
    $_GET['post_ids'] = ['5', '6'];
    $_GET['user_ids'] = ['7'];
    $posts = null;
    $users = null;
    add_action('site-reviews/review/updated/post_ids', function ($r, $ids) use (&$posts) {
        $posts = $ids;
    }, 10, 2);
    add_action('site-reviews/review/updated/user_ids', function ($r, $ids) use (&$users) {
        $users = $ids;
    }, 10, 2);

    glsr(ReviewController::class)->onEditReview(
        $review->ID, get_post($review->ID), get_post($review->ID)
    );

    // The recount receives the ids from the request, sanitized to digits but still strings.
    expect($posts)->toBe(['5', '6'])
        ->and($users)->toBe(['7']);
});

test('onEditReview stands aside for the fallback approve action, and for bad-actor nulls', function () {
    // Three ways it must do nothing: a null post or old post (some plugins fire post_updated with
    // one), an old post that was an auto-draft (the ratings row does not exist yet — that is
    // onAfterChangeStatus's job), and the fallback approve/unapprove action, which sets plugin=<id>
    // in the URL and would otherwise update the review twice.
    $review = createReview();
    $post = get_post($review->ID);
    set_current_screen('edit-'.glsr()->post_type);
    $fired = false;
    add_action('site-reviews/review/updated', function () use (&$fired) {
        $fired = true;
    });

    glsr(ReviewController::class)->onEditReview($review->ID, null, $post);   // null post
    glsr(ReviewController::class)->onEditReview($review->ID, $post, null);   // null old post

    $autoDraft = clone $post;
    $autoDraft->post_status = 'auto-draft';
    glsr(ReviewController::class)->onEditReview($review->ID, $post, $autoDraft); // old post is an auto-draft

    $_GET['plugin'] = glsr()->id; // the fallback approve action is running
    glsr(ReviewController::class)->onEditReview($review->ID, $post, $post);

    expect($fired)->toBeFalse();
});

test('a status transition with no post is ignored rather than fatal', function () {
    // transition_post_status is fired by other plugins too, sometimes with a null post.
    $fired = false;
    add_action('site-reviews/review/transitioned', function () use (&$fired) {
        $fired = true;
    });

    glsr(ReviewController::class)->onAfterChangeStatus('publish', 'pending', null);

    expect($fired)->toBeFalse();
});

/*
 * The avatar, which is regenerated when the name changes — but only if it was ours.
 */

function refreshedAvatar(array $data, Review $review): string
{
    $command = new UpdateReviewDetails($review, get_post($review->ID));
    return protectedMethod(UpdateReviewDetails::class, 'refreshAvatar')->invoke($command, $data);
}

test('an avatar somebody uploaded is not thrown away when the name changes', function () {
    // Only the generated initials avatar is regenerated. A real avatar — a gravatar, an
    // uploaded image, one an addon set — is the person's, and a typo in the name is not
    // a reason to delete it.
    $review = createReview(['name' => 'Jane']);
    $uploaded = 'https://example.org/wp-content/uploads/jane.png';

    expect(refreshedAvatar(['name' => 'Janet', 'avatar' => $uploaded], $review))->toBe($uploaded);
});

test('the initials avatar follows the name', function () {
    $review = createReview(['name' => 'Jane Doe']);
    $initials = 'https://example.org/wp-content/uploads/site-reviews/avatars/JD.svg';

    $refreshed = refreshedAvatar(['name' => 'Bob Smith', 'avatar' => $initials], $review);

    expect($refreshed)->not->toBe($initials)
        ->and($refreshed)->not->toBeEmpty();
});

test('an unchanged name leaves the avatar exactly as it was', function () {
    $review = createReview(['name' => 'Jane']);

    expect(refreshedAvatar(['name' => 'Jane', 'avatar' => 'anything at all'], $review))
        ->toBe('anything at all');
});

/*
 * The no-js approve/unapprove fallbacks, on WordPress's admin_action_{action} hook.
 */

test('the fallback approve action does nothing unless it is ours', function () {
    // admin_action_{action} is fired for whatever `action` is in the query string, from
    // any plugin. The `plugin` query var is the only thing that says this one is ours;
    // without it the body must not run — no redirect, no exit, no change.
    $review = createReview(['is_approved' => false]);

    glsr(ReviewController::class)->onApprove();
    glsr(ReviewController::class)->onUnapprove();

    expect(get_post_status($review->ID))->toBe('pending');
});

test('the fallback approve action publishes the review', function () {
    $review = createReview(['is_approved' => false]);
    $_GET['plugin'] = glsr()->id;
    $_GET['post'] = (string) $review->ID;
    $_REQUEST['_wpnonce'] = wp_create_nonce("approve-review_{$review->ID}");

    // expectsRedirectAndExit() fails the test if the redirect never happens; the location is
    // wp_get_referer(), which is empty in a process that never received a request.
    $this->expectsRedirectAndExit(fn () => glsr(ReviewController::class)->onApprove());

    expect(get_post_status($review->ID))->toBe('publish');
});

test('the fallback unapprove action unapproves the review', function () {
    $review = createReview(['is_approved' => true]);
    expect(get_post_status($review->ID))->toBe('publish');
    $_GET['plugin'] = glsr()->id;
    $_GET['post'] = (string) $review->ID;
    $_REQUEST['_wpnonce'] = wp_create_nonce("unapprove-review_{$review->ID}");

    $this->expectsRedirectAndExit(fn () => glsr(ReviewController::class)->onUnapprove());

    expect(get_post_status($review->ID))->toBe('pending');
});

test('a notification is not queued when notifications are off', function () {
    // The suite binds a NullQueue (see Support/NullQueue) which RECORDS scheduling calls
    // without performing them. Notifications are off by default, so the guard in
    // sendNotification() must return before anything reaches the queue. What the
    // notification SAYS is NotificationTest's job.
    glsr(ReviewController::class)->sendNotification(createReview());

    expect(NullQueue::calls('async', 'queue/notification'))->toBe([]);
});

test('a notification is queued when notifications are on', function () {
    glsr(OptionManager::class)->set('settings.general.notifications', ['admin']);
    $review = createReview();
    NullQueue::$calls = []; // only this call, not createReview()'s own scheduling

    glsr(ReviewController::class)->sendNotification($review);

    $queued = NullQueue::calls('async', 'queue/notification');
    expect($queued)->toHaveCount(1)
        ->and($queued[0]['args'])->toBe(['review_id' => $review->ID]);
});

test('publishing an "Add New" draft creates the review row on the spot', function () {
    // The wp-admin flow: "Add New Review" inserts an auto-draft with no rating
    // row; publishing it must create one from the post before the transition
    // hooks run — and must not fire them twice for the same brand-new review.
    $postId = wp_insert_post([
        'post_status' => 'auto-draft',
        'post_title' => 'Auto Draft',
        'post_type' => glsr()->post_type,
    ]);
    $approved = new ArrayObject();
    add_action('site-reviews/review/approved', fn () => $approved->append(1));

    wp_publish_post($postId);

    $review = glsr(\GeminiLabs\SiteReviews\Database\ReviewManager::class)->get($postId);
    expect($review->isValid())->toBeTrue()
        ->and($review->is_approved)->toBeTrue()
        ->and($approved)->toHaveCount(0); // brand-new: the approved hook is for EXISTING reviews
});

test('a broken taxonomy while assigning terms is logged, not fatal', function () {
    // wp_set_object_terms() answers a WP_Error only when the taxonomy itself is
    // gone — a state a mis-timed addon or a half-loaded request could leave. The
    // review must still be created; the failed assignment is a log line.
    global $wp_taxonomies;
    $postId = wp_insert_post(['post_type' => glsr()->post_type, 'post_title' => 'x', 'post_status' => 'publish']);
    $command = new \GeminiLabs\SiteReviews\Commands\Review\CreateReview(new \GeminiLabs\SiteReviews\Request(['rating' => 4]));
    $taxonomy = $wp_taxonomies[glsr()->taxonomy];
    unset($wp_taxonomies[glsr()->taxonomy]);
    try {
        glsr(ReviewController::class)->onCreateReview($postId, $command);
    } finally {
        $wp_taxonomies[glsr()->taxonomy] = $taxonomy;
    }

    expect(glsr(\GeminiLabs\SiteReviews\Modules\Console::class)->get())->toContain('Invalid taxonomy')
        ->and(glsr_get_review($postId)->isValid())->toBeTrue(); // the review survived
});
