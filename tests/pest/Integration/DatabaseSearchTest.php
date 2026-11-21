<?php

use GeminiLabs\SiteReviews\Database;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The four little search classes behind the review editor's autocompletes.
 *
 * Each turns a typed string into rows. AbstractSearch::search() forks on the string's shape before
 * either subclass sees it: empty matches nothing (no LIKE '%%' over the whole table), numeric is an
 * id lookup, anything else is a name search. The by-name paths and assigned-user search are pinned
 * in ReviewsCollectionTest; this covers the by-id paths, ->posts()/->users() hydration, and the
 * empty-term fork.
 *
 *   SearchAssignedPosts / SearchAssignedUsers   only among posts/users a review is ALREADY assigned
 *                                               to — finding the thing reviewed or the reviewer, not
 *                                               browsing the whole site.
 *   SearchPosts                                 any post of a searchable type, in the statuses and
 *                                               types its two filters give.
 *   SearchUsers                                 any user, for the "assign to user" box.
 */

beforeEach(function () {
    resetPluginState();
});

/*
 * Assigned posts.
 */

test('an assigned post can be found by name, and hydrated to a WP_Post', function () {
    $postId = createPost(['post_title' => 'The Grand Hotel']);
    createReview(['assigned_posts' => $postId]);

    $found = glsr(Database::class)->searchAssignedPosts('Grand')->posts();

    expect($found)->toHaveCount(1)
        ->and($found[0])->toBeInstanceOf(WP_Post::class)
        ->and($found[0]->ID)->toBe($postId);
});

test('an assigned post can be found by its id', function () {
    // A numeric term takes the searchById branch — the editor uses it to re-hydrate a post it
    // already has the id for, rather than round-tripping through the title.
    $postId = createPost(['post_title' => 'The Grand Hotel']);
    createReview(['assigned_posts' => $postId]);

    $found = glsr(Database::class)->searchAssignedPosts((string) $postId)->posts();

    expect($found)->toHaveCount(1)
        ->and($found[0]->ID)->toBe($postId);
});

test('a post with no review assigned to it is not offered', function () {
    createPost(['post_title' => 'The Grand Hotel']); // exists, but nobody reviewed it

    expect(glsr(Database::class)->searchAssignedPosts('Grand')->posts())->toBe([]);
});

test('the assigned post search follows the post statuses of its filter', function () {
    $postId = createPost(['post_title' => 'The Grand Hotel']);
    createReview(['assigned_posts' => $postId]);
    expect(glsr(Database::class)->searchAssignedPosts('Grand')->posts())->toHaveCount(1);

    add_filter('site-reviews/search/posts/post_status', fn ($statuses, $search) => 'assigned_posts' === $search ? ['draft'] : $statuses, 10, 2);
    expect(glsr(Database::class)->searchAssignedPosts('Grand')->posts())->toBe([])
        ->and(glsr(Database::class)->searchAssignedPosts((string) $postId)->posts())->toBe([]);

    add_filter('site-reviews/search/posts/post_status', '__return_empty_array', 20);
    expect(glsr(Database::class)->searchAssignedPosts('Grand')->posts())->toBe([]); // no status is no post, not a failed statement
});

/*
 * Posts.
 */

test('the post search finds a published post by name and by its id, and no draft', function () {
    $postId = createPost(['post_title' => 'The Grand Hotel']);
    createPost(['post_status' => 'draft', 'post_title' => 'The Grand Opening']);

    $byName = glsr(Database::class)->searchPosts('Grand')->posts();
    $byId = glsr(Database::class)->searchPosts((string) $postId)->posts();

    expect($byName)->toHaveCount(1)
        ->and($byName[0]->ID)->toBe($postId)
        ->and($byId)->toHaveCount(1)
        ->and($byId[0]->ID)->toBe($postId);
});

test('a post status and a post type that a filter adds are values of the statement, never a part of it', function () {
    $draftId = createPost(['post_status' => 'draft', 'post_title' => 'The Grand Hotel']);
    $value = "x') OR ('1'='1"; // written into the statement, this matches every post
    add_filter('site-reviews/search/posts/post_status', fn ($statuses) => array_merge($statuses, [$value]));
    add_filter('site-reviews/search/posts/post_type', fn ($types) => array_merge($types, [$value]));

    expect(glsr(Database::class)->searchPosts('Grand')->posts())->toBe([])
        ->and(glsr(Database::class)->searchPosts((string) $draftId)->posts())->toBe([]);

    add_filter('site-reviews/search/posts/post_status', fn ($statuses) => array_merge($statuses, ['draft']));
    expect(glsr(Database::class)->searchPosts('Grand')->posts())->toHaveCount(1); // a status the filter adds is searched
});

/*
 * Assigned users, by id — the by-name paths are in ReviewsCollectionTest.
 */

test('an assigned user can be found by their id', function () {
    $userId = createUser(['display_name' => 'Jane Doe']);
    createReview(['assigned_users' => $userId]);

    $found = glsr(Database::class)->searchAssignedUsers((string) $userId)->users();

    expect($found)->toHaveCount(1)
        ->and($found[0]->ID)->toBe($userId);
});

test('an empty search term matches nobody rather than everybody', function () {
    // The fork in AbstractSearch::search(): a blank term short-circuits to an empty result set
    // instead of a LIKE that matches every row in the table.
    createReview(['assigned_users' => createUser()]);

    expect(glsr(Database::class)->searchAssignedUsers('')->results())->toBe([])
        ->and(glsr(Database::class)->searchAssignedUsers('')->users())->toBe([]);
});

test('the assigned-user search renders nothing of its own', function () {
    // It feeds an autocomplete through ->users(); it has no HTML form, so it inherits the base
    // render() that returns an empty string (unlike SearchUsers, which does render).
    // A matching user is seeded, so a render() that printed its results would not be empty.
    $userId = createUser(['display_name' => 'Jane Doe']);
    createReview(['assigned_users' => $userId]);

    $search = glsr(Database::class)->searchAssignedUsers('Jane');

    expect($search->results())->not->toBe([])
        ->and($search->render())->toBe('');
});

/*
 * Any user.
 */

test('the user search finds any user by name, assigned a review or not', function () {
    $userId = createUser(['display_name' => 'Searchable Sam', 'user_login' => 'sams']);
    $otherId = createUser(['display_name' => 'Jane Doe', 'user_login' => 'janedoe']);

    $found = glsr(Database::class)->searchUsers('Searchable')->users();
    $ids = array_map(fn ($user) => $user->ID, $found);

    // A user whose login, display name and nicename all miss the term is not a result.
    expect($ids)->toContain($userId)
        ->and($ids)->not->toContain($otherId);
});

test('the user search finds any user by their id', function () {
    $userId = createUser(['display_name' => 'Sam']);

    $found = glsr(Database::class)->searchUsers((string) $userId)->users();

    expect($found)->toHaveCount(1)
        ->and($found[0]->ID)->toBe($userId);
});
