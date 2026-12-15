<?php


use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createReviews;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\restRequest;
use GeminiLabs\SiteReviews\Limits;

/*
 * The REST API, driven through rest_do_request() — the same path a real HTTP request takes,
 * permission callbacks and all.
 *
 * Routes:
 *
 *   site-reviews/v1/reviews            RestReviewController, registered by WordPress
 *   site-reviews/v1/reviews/<id>       because the post type declares it as its rest_controller_class
 *   site-reviews/v1/summary            RestSummaryController  ) both registered by
 *   site-reviews/v1/summary/rating                            ) RestController::registerRoutes
 *   site-reviews/v1/shortcodes/<name>/options/<option>   RestShortcodeController
 *
 * Every one requires a logged-in user (ReviewPermissions, get_summary_permissions_check,
 * get_items_permissions_check), so the logged-out cases are part of the contract.
 */

const REST_NS = 'site-reviews/v1';

beforeEach(function () {
    resetPluginState();
    // rest_api_init has not fired: this is a front-end request, not /wp-json.
    $GLOBALS['wp_rest_server'] = new WP_REST_Server();
    do_action('rest_api_init', $GLOBALS['wp_rest_server']);
});

afterEach(function () {
    unset($GLOBALS['wp_rest_server']);
});

function actAsAdmin(): int
{
    $userId = createUser(['role' => 'administrator']);
    wp_set_current_user($userId);
    return $userId;
}

test('registers its routes', function () {
    $routes = $GLOBALS['wp_rest_server']->get_routes();
    expect($routes)->toHaveKey('/'.REST_NS.'/reviews')
        ->toHaveKey('/'.REST_NS.'/reviews/(?P<id>[\d]+)')
        ->toHaveKey('/'.REST_NS.'/reviews/(?P<parent>[\d]+)/revisions') // rest_base, so WordPress's routes follow ours
        ->not->toHaveKey('/'.REST_NS.'/site-review/(?P<parent>[\d]+)/revisions')
        ->toHaveKey('/'.REST_NS.'/summary')
        ->toHaveKey('/'.REST_NS.'/summary/rating')
        ->toHaveKey('/'.REST_NS.'/shortcodes/(?P<shortcode>[a-z_]+)/options/(?P<option>[a-z_]+)')
        ->toHaveKey('/'.REST_NS.'/search/assigned-posts')
        ->toHaveKey('/'.REST_NS.'/search/assigned-users')
        ->toHaveKey('/'.REST_NS.'/search/posts')
        ->toHaveKey('/'.REST_NS.'/search/strings')
        ->toHaveKey('/'.REST_NS.'/search/users');
});

test('refuses to list reviews for a logged out visitor', function () {
    $response = restRequest('GET', '/'.REST_NS.'/reviews');
    expect($response->get_status())->toBe(401);
    expect($response->get_data()['code'])->toBe('rest_forbidden_context');
});

test('lists reviews for a permitted user', function () {
    actAsAdmin();
    createReviews(3);
    $response = restRequest('GET', '/'.REST_NS.'/reviews');
    expect($response->get_status())->toBe(200);
    expect($response->get_data())->toHaveCount(3);
});

test('gets a single review', function () {
    actAsAdmin();
    $review = createReview(['content' => 'A review fetched over REST.']);
    $response = restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID);
    expect($response->get_status())->toBe(200);
    $data = $response->get_data();
    expect($data['id'])->toBe($review->ID)
        ->and($data['content'])->toContain('A review fetched over REST.');
});

test('a filter can change the response of a review', function () {
    actAsAdmin();
    $review = createReview();
    $callback = function ($response, $filtered, $request) use ($review) {
        $response->data['extra'] = [$filtered->ID === $review->ID, $request->get_method()];
        return $response;
    };
    add_filter('site-reviews/rest-api/reviews/prepare', $callback, 10, 3);

    $single = restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID)->get_data();
    $listed = restRequest('GET', '/'.REST_NS.'/reviews')->get_data();
    remove_filter('site-reviews/rest-api/reviews/prepare', $callback);

    expect($single['extra'])->toBe([true, 'GET'])
        ->and($listed[0]['extra'])->toBe([true, 'GET']);
});

test('a review with no usable gmt date is answered with a derived date, not false', function () {
    // Both stored dates broken: SanitizeDate blanks them in Review::__construct, and the
    // response derives a gmt date rather than emitting mysql_to_rfc3339('') — which is
    // false, where the schema promises a string.
    $review = new GeminiLabs\SiteReviews\Review(['date' => '', 'date_gmt' => ''], false);
    $prepare = new GeminiLabs\SiteReviews\Controllers\Api\Version1\Response\PrepareReviewData(
        ['date_gmt'], $review, new WP_REST_Request('GET', '/'.REST_NS.'/reviews/0')
    );

    $data = $prepare->data();

    expect($data['date_gmt'])->toBeString()->toMatch('/^\d{4}-\d{2}-\d{2}T/');
});

test('returns a 404 for a review that does not exist', function () {
    actAsAdmin();
    $response = restRequest('GET', '/'.REST_NS.'/reviews/999999001');
    expect($response->get_status())->toBe(404);
});

test('creates a review', function () {
    actAsAdmin();
    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'content' => 'Created over the REST API.',
        'email' => 'rest@example.org',
        'name' => 'Rest Reviewer',
        'rating' => 4,
        'title' => 'Created over REST',
    ]);
    expect($response->get_status())->toBe(201);
    $data = $response->get_data();
    expect($data['rating'])->toEqual(4)
        ->and($data['content'])->toContain('Created over the REST API.');
    // The review really is in the database, not merely echoed back.
    expect(glsr_get_review($data['id'])->isValid())->toBeTrue();
});

test('refuses to create a review for a logged out visitor', function () {
    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'content' => 'Should never be created.',
        'rating' => 5,
    ]);
    expect($response->get_status())->toBe(401);
});

test('updates a review', function () {
    actAsAdmin();
    $review = createReview(['content' => 'Before the update.', 'rating' => 1]);
    $response = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, [
        'content' => 'After the update.',
        'rating' => 5,
    ]);
    expect($response->get_status())->toBe(200);
    expect(glsr_get_review($review->ID)->content)->toContain('After the update.');
    expect(glsr_get_review($review->ID)->rating)->toBe(5);
});

test('a name set over the REST API is stored as the form stores it', function () {
    actAsAdmin();
    $review = createReview();
    global $wpdb;
    foreach (['Jo "Ann" [gallery] {tag} `x`' => 'Jo Ann gallery tag x', 'Bob <b>B</b> & Co' => 'Bob B &amp; Co', 'jane@example.org' => 'jane'] as $sent => $stored) {
        expect(restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, ['name' => $sent])->get_status())->toBe(200);
        $row = $wpdb->get_var($wpdb->prepare('SELECT name FROM %i WHERE review_id = %d', glsr(\GeminiLabs\SiteReviews\Database\Tables\TableRatings::class)->tablename, $review->ID));
        expect($row)->toBe($stored, $sent);
    }
});

test('an argument over its maximum is refused before the route runs, and one at it reaches the field rules', function () {
    actAsAdmin();
    $post = fn (array $params) => restRequest('POST', '/'.REST_NS.'/reviews', $params + ['content' => 'Fine.', 'rating' => 4, 'title' => 'Fine']);
    $refused = fn (WP_REST_Response $response) => 'rest_invalid_param' === ($response->get_data()['code'] ?? '') ? array_keys($response->get_data()['data']['params']) : [];
    $tooMany = array_fill_keys(array_map(fn ($n) => "f{$n}", range(1, Limits::PROPERTIES + 1)), 'x');

    expect($refused($post(['title' => str_repeat('t', Limits::TEXT + 1)])))->toBe(['title'])
        ->and($refused($post(['custom' => $tooMany])))->toBe(['custom'])
        ->and($refused($post(['custom' => ['colour' => str_repeat('c', Limits::TEXT + 1)]])))->toBe(['custom'])
        ->and($refused($post(['custom' => ['deep' => ['deeper' => ['deepest' => ['x']]]]])))->toBe(['custom']) // a field's value holds two levels of lists and objects, no more
        ->and($post(['custom' => ['address' => ['city' => 'Paris'], 'colour' => 'blue', 'deep' => ['deeper' => ['deepest' => 'x']], 'sizes' => ['s', 'm']]])->get_status())->toBe(201)
        ->and($refused($post(['assigned_posts' => array_fill(0, Limits::ITEMS + 1, 1)])))->toBe(['assigned_posts'])
        ->and($refused($post(['avatar' => 'https://example.org/'.str_repeat('a', Limits::URL)])))->toBe(['avatar'])
        ->and($refused($post(['email' => str_repeat('e', Limits::EMAIL + 1)])))->toBe(['email']);
    $review = createReview();
    expect($refused(restRequest('GET', '/'.REST_NS.'/reviews', ['_hide' => str_repeat('h', Limits::TEXT_LINE + 1)])))->toBe(['_hide'])
        ->and($refused(restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID, ['_rendered_hide' => str_repeat('h', Limits::TEXT_LINE + 1)])))->toBe(['_rendered_hide'])
        ->and(restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID, ['_hide' => str_repeat('h', Limits::TEXT_LINE), '_rendered' => true])->get_status())->toBe(200)
        ->and($refused(restRequest('GET', '/'.REST_NS.'/summary', ['email' => str_repeat('e', Limits::EMAIL + 1)])))->toBe(['email'])
        ->and($refused(restRequest('GET', '/'.REST_NS.'/summary', ['assigned_users' => array_fill(0, Limits::ITEMS + 1, 'u')])))->toBe(['assigned_users'])
        ->and($refused(restRequest('GET', '/'.REST_NS.'/search/posts', ['search' => str_repeat('s', Limits::SEARCH + 1)])))->toBe(['search'])
        ->and(restRequest('GET', '/'.REST_NS.'/search/posts', ['search' => str_repeat('s', Limits::SEARCH)])->get_status())->toBe(200)
        ->and($refused(restRequest('GET', '/'.REST_NS.'/search/strings', ['exclude' => array_fill(0, Limits::ITEMS_MANY + 1, 'id')])))->toBe(['exclude'])
        ->and($refused(restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/assigned_posts', ['include' => str_repeat('1,', Limits::IDS)])))->toBe(['include']);
});

test('deletes a review', function () {
    actAsAdmin();
    $review = createReview();
    $response = restRequest('DELETE', '/'.REST_NS.'/reviews/'.$review->ID, ['force' => true]);
    expect($response->get_status())->toBe(200);
    expect($response->get_data()['deleted'])->toBeTrue();
    expect(get_post($review->ID))->toBeNull();
    // Not merely gone from the database: gone from the review cache too. The
    // rating row is cascaded away by the foreign key before deleteRating() runs,
    // so the purge cannot be conditional on that delete affecting a row.
    expect(glsr_get_review($review->ID)->isValid())->toBeFalse();
});

test('returns the rating summary', function () {
    actAsAdmin();
    createReview(['rating' => 5]);
    createReview(['rating' => 3]);
    $response = restRequest('GET', '/'.REST_NS.'/summary');
    expect($response->get_status())->toBe(200);
    expect($response->get_data()['average'])->toBe(4) // Arguments::toArray JSON round-trips, so a whole average arrives as an int
        ->and($response->get_data()['reviews'])->toBe(2);
});

test('returns the summary of only the reviews assigned to a post', function () {
    actAsAdmin();
    $postId = createPost();
    createReview(['assigned_posts' => $postId, 'rating' => 1]);
    createReview(['rating' => 5]); // not assigned
    $response = restRequest('GET', '/'.REST_NS.'/summary', ['assigned_posts' => $postId]);
    expect($response->get_status())->toBe(200);
    // A controller that ignored assigned_posts would return the site-wide summary: 2 reviews, average 3.
    expect($response->get_data()['average'])->toBe(1)
        ->and($response->get_data()['reviews'])->toBe(1);
});

test('refuses to return a summary to a logged out visitor', function () {
    $response = restRequest('GET', '/'.REST_NS.'/summary');
    expect($response->get_status())->toBe(401);
});

test('fetches a shortcode option list', function () {
    // The endpoint feeds the editor dialogs' dropdowns: {id, title} rows for the option named
    // in the request. assigned_posts always leads with its two placeholder rows, then the
    // matching pages.
    actAsAdmin();
    $postId = createPost(['post_title' => 'Fetched through the shortcode endpoint']);
    $response = restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/assigned_posts', [
        'search' => 'Fetched through',
    ]);
    expect($response->get_status())->toBe(200);
    expect($response->get_data())->toBe([
        ['id' => 'post_id', 'title' => 'The Current Page'],
        ['id' => 'parent_id', 'title' => 'The Parent Page'],
        ['id' => $postId, 'title' => 'Fetched through the shortcode endpoint'],
    ]);
});

test('rejects an unknown shortcode', function () {
    actAsAdmin();
    $response = restRequest('GET', '/'.REST_NS.'/shortcodes/not_a_shortcode/options/hide');
    expect($response->get_status())->toBe(404);
    expect($response->get_data()['code'])->toBe('glsr_invalid_shortcode');
    expect(restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/not_an_option')->get_data())->toBe([]);
    expect(restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/get')->get_data())->toBe([]); // a public method of the manager is not an option
});

test('the option in the path wins over an option in the query', function () {
    actAsAdmin();
    $response = restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/assigned_posts', ['option' => 'assigned_users']);
    expect($response->get_status())->toBe(200);
    expect(array_column($response->get_data(), 'id'))->toContain('post_id'); // assigned_users never answers the placeholder rows
});

test('refuses a shortcode option list to a logged out visitor', function () {
    $response = restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/hide');
    expect($response->get_status())->toBe(401);
    expect($response->get_data()['code'])->toBe('glsr_forbidden');
});

test('the option lists, which include the users of the site, are refused to a user who cannot see the reviews', function () {
    createUser(['display_name' => 'Somebody Searchable', 'role' => 'subscriber']);
    wp_set_current_user(createUser(['role' => 'subscriber']));
    foreach (['assigned_posts', 'assigned_users', 'author'] as $option) {
        $response = restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/'.$option);
        expect($response->get_status())->toBe(403);
        expect($response->get_data()['code'])->toBe('glsr_forbidden');
    }

    wp_set_current_user(createUser(['role' => 'contributor']));
    $response = restRequest('GET', '/'.REST_NS.'/shortcodes/site_reviews/options/assigned_users', ['search' => 'Searchable']);
    expect($response->get_status())->toBe(200);
    expect(array_column($response->get_data(), 'title'))->toContain('Somebody Searchable');
});

/*
 * The searches of the dropdowns in the admin: site-reviews/v1/search/<subject>.
 */

test('the admin searches are refused to a visitor and to a user who cannot see the reviews', function () {
    foreach (['assigned-posts', 'assigned-users', 'posts', 'users'] as $subject) {
        $route = '/'.REST_NS.'/search/'.$subject;
        wp_set_current_user(0);
        $visitor = restRequest('GET', $route, ['search' => 'a']);
        expect($visitor->get_status())->toBe(401);
        expect($visitor->get_data()['code'])->toBe('glsr_forbidden'); // a glsr_ code is the route's answer, not a blocked REST API
        wp_set_current_user(createUser(['role' => 'subscriber']));
        $subscriber = restRequest('GET', $route, ['search' => 'a']);
        expect($subscriber->get_status())->toBe(403);
        expect($subscriber->get_data()['code'])->toBe('glsr_forbidden');
        wp_set_current_user(createUser(['role' => 'contributor']));
        expect(restRequest('GET', $route, ['search' => 'a'])->get_status())->toBe(200);
    }
});

test('the assigned posts search only offers posts that have a review', function () {
    // Offering a page with no review on it would be offering a filter that can only return nothing.
    actAsAdmin();
    $assigned = createPost(['post_title' => 'Reviewed Page']);
    createPost(['post_title' => 'Unreviewed Page']);
    createReview(['assigned_posts' => $assigned]);

    $response = restRequest('GET', '/'.REST_NS.'/search/assigned-posts', ['search' => 'Page']);

    expect($response->get_data())->toBe([['id' => $assigned, 'title' => 'Reviewed Page']]);
    expect(restRequest('GET', '/'.REST_NS.'/search/assigned-posts', ['search' => (string) $assigned])->get_data())
        ->toBe([['id' => $assigned, 'title' => 'Reviewed Page']]); // a number is searched as an ID
    expect(restRequest('GET', '/'.REST_NS.'/search/assigned-posts')->get_data())->toBe([]);
});

test('the assigned users search only offers users that have a review', function () {
    actAsAdmin();
    $assigned = createUser(['display_name' => 'Reviewed Person']);
    createUser(['display_name' => 'Unreviewed Person']);
    createReview(['assigned_users' => $assigned]);

    $response = restRequest('GET', '/'.REST_NS.'/search/assigned-users', ['search' => 'Person']);

    expect($response->get_data())->toBe([[
        'id' => $assigned,
        'nickname' => get_userdata($assigned)->user_nicename,
        'title' => 'Reviewed Person',
        'url' => get_author_posts_url($assigned),
    ]]);
});

test('the users search offers every user, by name or by ID, with what the editor prints', function () {
    // The author of a review may have no review assigned to them. The editor's assigned users
    // box prints the nicename beside the name and links the author page.
    actAsAdmin();
    $userId = createUser(['display_name' => 'Jane Author', 'user_nicename' => 'jane']);
    $user = ['id' => $userId, 'nickname' => 'jane', 'title' => 'Jane Author', 'url' => get_author_posts_url($userId)];

    $byName = restRequest('GET', '/'.REST_NS.'/search/users', ['search' => 'Jane Author'])->get_data();
    $byId = restRequest('GET', '/'.REST_NS.'/search/users', ['search' => (string) $userId])->get_data();

    expect($byName)->toContain($user);
    expect($byId)->toBe([$user]);
});

test('the posts search offers every published post, reviewed or not, with its link', function () {
    actAsAdmin();
    $postId = createPost(['post_title' => 'Unreviewed Page']);
    createPost(['post_status' => 'draft', 'post_title' => 'Unreviewed Draft']);

    $response = restRequest('GET', '/'.REST_NS.'/search/posts', ['search' => 'Unreviewed']);

    expect($response->get_data())->toBe([['id' => $postId, 'title' => 'Unreviewed Page', 'url' => get_permalink($postId)]]);
    expect(restRequest('GET', '/'.REST_NS.'/search/posts', ['search' => (string) $postId])->get_data())->toHaveCount(1); // a number is searched as an ID
});

test('the post searches answer with a title as text, which the script prints as it is', function () {
    actAsAdmin();
    $postId = createPost(['post_title' => 'Fish &amp; Chips at "Bob\'s" <Bar>']);
    createReview(['assigned_posts' => $postId]);

    $posts = restRequest('GET', '/'.REST_NS.'/search/posts', ['search' => 'Fish'])->get_data();
    $assigned = restRequest('GET', '/'.REST_NS.'/search/assigned-posts', ['search' => 'Fish'])->get_data();

    expect($posts[0]['title'])->toContain('Fish & Chips')
        ->and($posts[0]['title'])->not->toContain('&#')
        ->and($posts[0]['title'])->not->toContain('&amp;')
        ->and($assigned[0]['title'])->toContain('Fish & Chips')
        ->and($assigned[0]['title'])->not->toContain('&amp;');
});

test('the strings search is for whoever may change the settings, and leaves out the excluded ids', function () {
    wp_set_current_user(createUser(['role' => 'editor'])); // may see the reviews, may not change the settings
    $refused = restRequest('GET', '/'.REST_NS.'/search/strings', ['search' => 'Your review']);
    expect($refused->get_status())->toBe(403);
    expect($refused->get_data()['code'])->toBe('glsr_forbidden');

    actAsAdmin();
    $found = restRequest('GET', '/'.REST_NS.'/search/strings', ['search' => 'Your review'])->get_data();
    expect($found)->not->toBeEmpty();
    expect($found[0])->toHaveKeys(['desc', 'domain', 'id', 'p1', 's1', 'text']);
    expect($found[0]['text'])->toMatch('/your review/i');

    $excluded = restRequest('GET', '/'.REST_NS.'/search/strings', ['exclude' => [$found[0]['id']], 'search' => 'Your review'])->get_data();
    expect(array_column($excluded, 'id'))->not->toContain($found[0]['id']);
});

/*
 * =============================================================================
 * WHO MAY DO WHAT
 * =============================================================================
 *
 * The permission callbacks (ReviewPermissions) are the only thing between the REST API and
 * anybody on the internet who can find /wp-json. The happy paths above prove the routes work;
 * these prove they say NO — which is the half that matters, and the half that is silent when
 * it breaks. A permission callback that wrongly returns true does not throw, does not log, and
 * does not fail any test that only checks the happy path.
 *
 * Two things are worth naming because they are easy to get backwards:
 *
 *   - a review is PUBLIC content on the front end, and the REST API still refuses to list it
 *     to a logged-out visitor. That is deliberate: the API returns the email address, the IP
 *     address and the moderation state, none of which the front end ever renders.
 *   - `context=edit` is not decoration. It is what decides whether the response carries the
 *     personal data at all, so it has its own capability check on every read route.
 */

function actAs(string $role): int
{
    $userId = createUser(['role' => $role]);
    wp_set_current_user($userId);

    return $userId;
}

test('a logged out visitor cannot read a single review either', function () {
    // The list route refuses before looking; the single route looks the review up first and
    // then refuses through has_read_permission — same answer, different gate.
    $review = createReview();

    $response = restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID);

    expect($response->get_status())->toBe(401)
        ->and($response->get_data()['code'])->toBe('rest_cannot_view');
});

test('terms the user may not assign are refused, on create and on update', function () {
    // Authors carry assign_site-review_terms by default, so the denial is a per-user cap
    // removal — the state a site with a role manager plugin is in.
    $termId = \GeminiLabs\SiteReviews\Tests\createTerm(['taxonomy' => glsr()->taxonomy]);
    $review = createReview();
    actAs('author');
    // on the LIVE current-user object: wp_set_current_user() with the same id early-returns
    // without re-reading caps, so a denial written to a fresh WP_User would not be seen
    wp_get_current_user()->add_cap('assign_site-review_terms', false);

    $create = restRequest('POST', '/'.REST_NS.'/reviews', [
        'assigned_terms' => [$termId],
        'content' => 'With a term',
        'rating' => 5,
        'title' => 'With a term',
    ]);
    expect($create->get_status())->toBe(403)
        ->and($create->get_data()['code'])->toBe('rest_cannot_assign_term');

    // and on update of the author's own review, where the edit check itself passes
    $ownReview = createReview();
    $update = restRequest('PUT', '/'.REST_NS.'/reviews/'.$ownReview->ID, [
        'assigned_terms' => [$termId],
    ]);
    expect($update->get_data()['code'])->toBe('rest_cannot_assign_term');
});

test('a term that does not exist is not a permission problem', function () {
    // Invalid terms are rejected later by validation; the permission gate skips them so a
    // stale id in a saved form cannot turn into a misleading 403.
    actAsAdmin();

    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'assigned_terms' => [999999001],
        'content' => 'Bogus term',
        'rating' => 5,
        'title' => 'Bogus term',
    ]);

    expect($response->get_status())->toBe(201);
});

test('an update cannot hand the review to somebody else without the capability', function () {
    $victim = createUser(['role' => 'administrator']);
    actAs('author');
    $own = createReview(); // created as the author, so the edit check itself passes

    $response = restRequest('PUT', '/'.REST_NS.'/reviews/'.$own->ID, [
        'author' => $victim,
        'title' => 'Reattributed',
    ]);

    expect($response->get_status())->toBe(403)
        ->and($response->get_data()['code'])->toBe('rest_cannot_edit_others');
});

test('an editor of others\' posts may reattribute a review', function () {
    $other = createUser();
    actAsAdmin();
    $review = createReview();

    $response = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, [
        'author' => $other,
        'title' => 'Reattributed by an admin',
    ]);

    expect($response->get_status())->toBe(200)
        ->and($response->get_data()['author'])->toBe($other)
        ->and((int) get_post_field('post_author', $review->ID))->toBe($other);
    expect(glsr_get_review($review->ID)->name)->toBe($review->name);
});

test('an update without an author keeps the user of the review', function () {
    $other = createUser();
    $review = createReview(['author_id' => $other]);
    actAsAdmin();

    restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, ['title' => 'Retitled']);
    restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, ['author' => 0, 'title' => 'Retitled again']);

    expect((int) get_post_field('post_author', $review->ID))->toBe($other);
});

test('an author that does not exist is refused, on create and on update', function () {
    $review = createReview();
    actAsAdmin();

    foreach ([['POST', ''], ['PUT', '/'.$review->ID]] as [$method, $path]) {
        $response = restRequest($method, '/'.REST_NS.'/reviews'.$path, [
            'author' => 999999001,
            'content' => 'Nobody wrote this',
            'rating' => 5,
            'title' => 'Nobody',
        ]);
        expect($response->get_status())->toBe(400)
            ->and($response->get_data()['code'])->toBe('rest_invalid_author');
    }
});

test('author_id needs the same capability as author', function () {
    $victim = createUser(['role' => 'administrator']);
    actAs('author');
    $own = createReview();

    foreach ([['POST', ''], ['PUT', '/'.$own->ID]] as [$method, $path]) {
        $response = restRequest($method, '/'.REST_NS.'/reviews'.$path, [
            'author_id' => $victim,
            'content' => 'Words put in their mouth',
            'rating' => 5,
            'title' => 'Not mine',
        ]);
        expect($response->get_status())->toBe(403)
            ->and($response->get_data()['code'])->toBe('rest_cannot_edit_others');
    }
});

test('a subscriber cannot read the personal data on a review', function () {
    // A subscriber is a logged-in user — the login check alone is not enough. `context=edit` is
    // what unwraps the email, the IP address and the moderation state, and it takes edit_posts.
    $review = createReview(['email' => 'jane@example.org', 'ip_address' => '203.0.113.9']);
    actAs('subscriber');

    $response = restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID, ['context' => 'edit']);

    expect($response->get_status())->toBe(403)
        ->and($response->get_data()['code'])->toBe('rest_forbidden_context');
    expect((string) wp_json_encode($response->get_data()))->not->toContain('jane@example.org');
});

test('a reviewer\'s email and IP address are given only to a user who may edit the review', function () {
    $approved = createReview(['email' => 'jane@example.org', 'ip_address' => '203.0.113.9']);
    $pending = createReview(['email' => 'jack@example.org', 'ip_address' => '203.0.113.10', 'is_approved' => false]);
    $item = fn (int $id) => restRequest('GET', '/'.REST_NS.'/reviews/'.$id, ['context' => 'edit'])->get_data();
    $rows = fn () => array_column(restRequest('GET', '/'.REST_NS.'/reviews', ['context' => 'edit', 'status' => 'all'])->get_data(), null, 'id');

    foreach (['contributor', 'author'] as $role) {
        actAs($role);
        expect($item($approved->ID))->not->toHaveKey('email', $role)
            ->and($item($approved->ID))->not->toHaveKey('ip_address', $role)
            ->and($rows()[$approved->ID])->not->toHaveKey('email', $role)
            ->and($rows()[$approved->ID])->not->toHaveKey('ip_address', $role)
            ->and($item($pending->ID)['code'] ?? '')->toBe('rest_cannot_view', $role);
    }
    $authorId = actAs('author');
    $own = createReview(['author_id' => $authorId, 'email' => 'own@example.org', 'ip_address' => '203.0.113.11']);
    expect($item($own->ID)['email'])->toBe('own@example.org')
        ->and($item($own->ID)['ip_address'])->toBe('203.0.113.11')
        ->and($rows()[$own->ID]['email'])->toBe('own@example.org');
    foreach (['editor', 'administrator'] as $role) {
        actAs($role);
        expect($item($approved->ID)['email'])->toBe('jane@example.org', $role)
            ->and($item($pending->ID)['ip_address'])->toBe('203.0.113.10', $role)
            ->and($rows()[$pending->ID]['email'])->toBe('jack@example.org', $role);
    }
});

test('a subscriber cannot list the reviews in the edit context either', function () {
    createReview();
    actAs('subscriber');

    expect(restRequest('GET', '/'.REST_NS.'/reviews', ['context' => 'edit'])->get_status())->toBe(403);
});

test('an unapproved review is not readable by somebody who cannot moderate', function () {
    // The one that would be a leak. An unapproved review is one a site owner has NOT agreed to
    // publish — a spam accusation, a competitor's libel, somebody's phone number. It is not
    // front-end content and it must not be readable by any logged-in account.
    $review = createReview(['is_approved' => false, 'content' => 'Not published yet.']);
    actAs('subscriber');

    $response = restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID);

    expect($response->get_status())->toBe(403)
        ->and($response->get_data()['code'])->toBe('rest_cannot_view');
    expect((string) wp_json_encode($response->get_data()))->not->toContain('Not published yet.');
});

test('a contributor cannot approve their own pending review', function () {
    // A review submitted while logged in belongs to the submitter, so a contributor may edit their
    // own. Approving it is publishing, which they may not do. The status an update writes comes
    // from is_approved (UpdateReviewDefaults::normalize()), which the schema marks readonly but
    // update_item() passes through, so is_approved is the field the check has to read.
    actAs('contributor');
    $review = createReview(['is_approved' => false, 'content' => 'Waiting for moderation.']);

    $response = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, [
        'is_approved' => true,
        'status' => 'pending',
    ]);

    expect($response->get_status())->toBe(403)
        ->and($response->get_data()['code'])->toBe('rest_cannot_publish');
    expect(glsr_get_review($review->ID)->is_approved)->toBeFalse();

    // editing their own pending review is still theirs
    $edit = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, ['content' => 'Still waiting.']);
    expect($edit->get_status())->toBe(200);
    expect(glsr_get_review($review->ID)->content)->toContain('Still waiting.');

    // and somebody who may publish approves it
    actAsAdmin();
    $approve = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, ['is_approved' => true]);
    expect($approve->get_status())->toBe(200);
    expect(get_post_status($review->ID))->toBe('publish');
    expect(glsr_get_review($review->ID)->is_approved)->toBeTrue();
});

test('a subscriber cannot create a review', function () {
    actAs('subscriber');

    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'content' => 'Let me in',
        'rating' => 5,
        'title' => 'A review',
    ]);

    expect($response->get_status())->toBe(403)
        ->and($response->get_data()['code'])->toBe('rest_cannot_create');
});

test('a review cannot be created under somebody else\'s name', function () {
    // `author` is who the review is attributed to. Without this check, any account able to
    // create a review could publish one as the site owner.
    $victim = createUser(['role' => 'administrator']);
    actAs('author'); // may create posts, may NOT edit others'

    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'author' => $victim,
        'content' => 'Words put in their mouth',
        'rating' => 5,
        'title' => 'Not mine',
    ]);

    expect($response->get_status())->toBe(403)
        ->and($response->get_data()['code'])->toBe('rest_cannot_edit_others');
});

test('a review can be created under your own name', function () {
    // The other side of the same check — it must not lock somebody out of authoring their own.
    $userId = actAs('administrator');

    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'author' => $userId,
        'content' => 'My own review',
        'rating' => 5,
        'title' => 'Mine',
    ]);

    expect($response->get_status())->toBe(201);
});

test('an editor of others\' posts may create a review for another user', function () {
    $other = createUser();
    actAsAdmin();

    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'author' => $other,
        'content' => 'Written for somebody else',
        'name' => 'Jane',
        'rating' => 5,
        'title' => 'Theirs',
    ]);

    $review = glsr_get_review($response->get_data()['id']);
    expect($response->get_status())->toBe(201)
        ->and($response->get_data()['author'])->toBe($other)
        ->and($review->author_id)->toBe($other)
        ->and($review->name)->toBe('Jane');
});

test('a review that already exists cannot be created again', function () {
    $review = createReview();
    actAsAdmin();

    $response = restRequest('POST', '/'.REST_NS.'/reviews', [
        'content' => 'Again',
        'id' => $review->ID,
        'rating' => 5,
        'title' => 'Again',
    ]);

    expect($response->get_status())->toBe(400)
        ->and($response->get_data()['code'])->toBe('rest_review_exists');
});

test('a subscriber cannot edit or delete a review', function () {
    $review = createReview();
    actAs('subscriber');

    $update = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, ['title' => 'Rewritten']);
    expect($update->get_status())->toBe(403)
        ->and($update->get_data()['code'])->toBe('rest_cannot_edit');

    $delete = restRequest('DELETE', '/'.REST_NS.'/reviews/'.$review->ID, ['force' => true]);
    expect($delete->get_status())->toBe(403)
        ->and($delete->get_data()['code'])->toBe('rest_cannot_delete');

    // and it is still there, and still says what it said
    expect(get_post($review->ID))->not->toBeNull();
});

/*
 * The controller's own plumbing: the _rendered variants (what the editor preview and the
 * frontend javascript consume), the trash-vs-force delete split, pagination, and the
 * failure statuses.
 */

test('a delete without force moves the review to the trash, once', function () {
    actAsAdmin();
    $review = createReview();

    $first = restRequest('DELETE', '/'.REST_NS.'/reviews/'.$review->ID);
    expect($first->get_status())->toBe(200);
    expect(get_post_status($review->ID))->toBe('trash');

    $again = restRequest('DELETE', '/'.REST_NS.'/reviews/'.$review->ID);
    expect($again->get_status())->toBe(410)
        ->and($again->get_data()['code'])->toBe('rest_already_trashed');
});

test('a creation the plugin refuses is a 500, not a phantom review', function () {
    actAsAdmin();
    add_filter('wp_insert_post_empty_content', '__return_true'); // the post cannot be inserted
    try {
        $response = restRequest('POST', '/'.REST_NS.'/reviews', [
            'content' => 'Doomed',
            'rating' => 5,
            'title' => 'Doomed',
        ]);
    } finally {
        remove_filter('wp_insert_post_empty_content', '__return_true');
    }

    expect($response->get_status())->toBe(500)
        ->and($response->get_data()['code'])->toBe('rest_review_create_item');
});

test('an update the plugin refuses is a 500', function () {
    actAsAdmin();
    $review = createReview();
    $fake = new class() extends \GeminiLabs\SiteReviews\Database {
        public function update(string $table, array $data, array $where)
        {
            return false; // the ratings table cannot be written
        }
    };
    $original = glsr(\GeminiLabs\SiteReviews\Database::class);
    glsr()->alias(\GeminiLabs\SiteReviews\Database::class, $fake);
    try {
        $response = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, ['rating' => 1]);
    } finally {
        glsr()->alias(\GeminiLabs\SiteReviews\Database::class, $original);
    }

    expect($response->get_status())->toBe(500)
        ->and($response->get_data()['code'])->toBe('rest_update_review');
});

test('the rendered variants return html, not fields', function () {
    actAsAdmin();
    $review = createReview(['content' => 'Rendered over REST.']);

    $item = restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID, ['_rendered' => 1]);
    expect($item->get_data()['rendered'])->toContain('Rendered over REST.');

    $items = restRequest('GET', '/'.REST_NS.'/reviews', ['_rendered' => 1]);
    expect($items->get_data())->toHaveKeys(['pagination', 'rendered']);
    expect($items->get_data()['rendered'])->toContain('Rendered over REST.');

    $created = restRequest('POST', '/'.REST_NS.'/reviews', [
        '_rendered' => 1,
        'content' => 'Created and rendered.',
        'rating' => 4,
        'title' => 'Created rendered',
    ]);
    expect($created->get_status())->toBe(201);
    expect($created->get_data()['rendered'])->toContain('Created and rendered.');

    $updated = restRequest('PUT', '/'.REST_NS.'/reviews/'.$review->ID, [
        '_rendered' => 1,
        'content' => 'Updated and rendered.',
    ]);
    expect($updated->get_data()['rendered'])->toContain('Updated and rendered.');
});

test('the collection is paginated with headers and prev/next links', function () {
    actAsAdmin();
    createReviews(3);

    $response = restRequest('GET', '/'.REST_NS.'/reviews', ['page' => 2, 'per_page' => 1]);

    expect($response->get_status())->toBe(200);
    $headers = $response->get_headers();
    expect($headers['X-WP-Total'])->toBe('3')
        ->and($headers['X-WP-TotalPages'])->toBe('3');
    expect($headers['Link'])->toContain('rel="prev"')
        ->toContain('rel="next"');
});

test('a page past the end is a 400 — or clamped, when rendering html', function () {
    actAsAdmin();
    createReviews(2);

    expect(restRequest('GET', '/'.REST_NS.'/reviews', ['page' => 5, 'per_page' => 1])->get_status())
        ->toBe(400);

    // the rendered variant serves the frontend's load-more, which clamps instead of failing
    $rendered = restRequest('GET', '/'.REST_NS.'/reviews', [
        '_rendered' => 1, 'page' => 5, 'per_page' => 1,
    ]);
    expect($rendered->get_status())->toBe(200);
    expect($rendered->get_headers()['Link'])->toContain('rel="prev"');
});

test('a review advertises its revisions, author and replies links', function () {
    $userId = actAsAdmin();
    $review = createReview(['author_id' => $userId]); // owned, so the author link appears
    wp_update_post(['ID' => $review->ID, 'post_content' => 'Edited, so revised.']); // writes a revision

    add_post_type_support(glsr()->post_type, 'comments');
    try {
        $response = restRequest('GET', '/'.REST_NS.'/reviews/'.$review->ID, ['context' => 'edit']);
    } finally {
        remove_post_type_support(glsr()->post_type, 'comments');
    }

    $links = $response->get_links();
    expect($links)->toHaveKey('predecessor-version')
        ->toHaveKey('author') // empty($review->user_id) answers through the KEY_ALIASES now
        ->toHaveKey('replies')
        ->toHaveKey('https://api.w.org/action-publish'); // the edit-context action links
    expect($links['version-history'][0]['attributes']['count'])->toBeGreaterThan(0);
    expect($links['author'][0]['href'])->toContain("users/{$userId}");
});

test('a delete that wordpress refuses is a 500, forced or trashed', function () {
    // Core's own short-circuit filters stand in for the database failure.
    actAsAdmin();
    $review = createReview();

    add_filter('pre_delete_post', '__return_false');
    try {
        $forced = restRequest('DELETE', '/'.REST_NS.'/reviews/'.$review->ID, ['force' => true]);
    } finally {
        remove_filter('pre_delete_post', '__return_false');
    }
    expect($forced->get_status())->toBe(500)
        ->and($forced->get_data()['code'])->toBe('rest_cannot_delete');

    add_filter('pre_trash_post', '__return_false');
    try {
        $trashed = restRequest('DELETE', '/'.REST_NS.'/reviews/'.$review->ID);
    } finally {
        remove_filter('pre_trash_post', '__return_false');
    }
    expect($trashed->get_status())->toBe(500)
        ->and($trashed->get_data()['code'])->toBe('rest_cannot_delete');
});

test('editing or deleting a review that does not exist is a 404, not a 403', function () {
    // The distinction matters: a 403 on a non-existent id tells an attacker the id space is
    // guarded; a 404 tells them nothing. Both routes check validity BEFORE capability.
    actAsAdmin();

    expect(restRequest('PUT', '/'.REST_NS.'/reviews/999999', ['title' => 'x'])->get_status())->toBe(404);
    expect(restRequest('DELETE', '/'.REST_NS.'/reviews/999999', ['force' => true])->get_status())->toBe(404);
});

/*
 * The summary controller's remaining surface: the rendered star-rating endpoint the
 * frontend widgets poll, the rendered summary, and the schema.
 */

test('the rating endpoint returns the stars, rendered and as numbers', function () {
    actAsAdmin();
    createReview(['rating' => 5]);
    createReview(['rating' => 4]);

    $response = restRequest('GET', '/'.REST_NS.'/summary/rating');

    expect($response->get_status())->toBe(200);
    $data = $response->get_data();
    expect($data['rendered'])->toContain('glsr-star')
        ->and($data['average'])->toEqual(4.5)
        ->and($data['reviews'])->toBe(2);
});

test('the rendered summary returns html', function () {
    actAsAdmin();
    createReview(['rating' => 5]);

    $response = restRequest('GET', '/'.REST_NS.'/summary', ['_rendered' => 1]);

    expect($response->get_status())->toBe(200);
    expect($response->get_data()['rendered'])->toContain('glsr');
});

test('the summary declares its schema', function () {
    $controller = new \GeminiLabs\SiteReviews\Controllers\Api\Version1\RestSummaryController();

    $schema = $controller->schema();
    expect($schema)->toHaveKey('properties');
    expect($controller->schema())->toBe($schema); // memoised
});

/*
 * The list table's filter preference: registered user meta, saved through WordPress's own users route.
 */

test('the filters a user switches on are saved through wp/v2/users/me, and only filters that exist', function () {
    $userId = actAsAdmin();
    $key = 'edit_'.glsr()->post_type.'_filters';

    $saved = restRequest('PUT', '/wp/v2/users/me', ['meta' => [$key => ['author', 'rating']]]);
    expect($saved->get_status())->toBe(200);
    expect($saved->get_data()['meta'][$key])->toBe(['author', 'rating']);
    expect(get_user_meta($userId, $key, true))->toBe(['author', 'rating']);

    $emptied = restRequest('PUT', '/wp/v2/users/me', ['meta' => [$key => []]]);
    expect($emptied->get_status())->toBe(200);
    expect(get_user_meta($userId, $key, true))->toBe([]);

    $refused = restRequest('PUT', '/wp/v2/users/me', ['meta' => [$key => ['invented']]]);
    expect($refused->get_status())->toBe(400);
    expect(get_user_meta($userId, $key, true))->toBe([]);
});

test('the filter preference shows in the edit context only', function () {
    actAsAdmin();
    $key = 'edit_'.glsr()->post_type.'_filters';

    expect(restRequest('GET', '/wp/v2/users/me', ['context' => 'edit'])->get_data()['meta'])->toHaveKey($key);
    expect(restRequest('GET', '/wp/v2/users/me', ['context' => 'view'])->get_data()['meta'] ?? [])->not->toHaveKey($key);
});
