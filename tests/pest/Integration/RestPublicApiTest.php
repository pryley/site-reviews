<?php

use GeminiLabs\SiteReviews\Controllers\Api\Version1\AbstractRestController;
use GeminiLabs\SiteReviews\Controllers\RestController;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Encryption;
use GeminiLabs\SiteReviews\Modules\Honeypot;
use GeminiLabs\SiteReviews\Modules\Validators\TurnstileValidator;
use GeminiLabs\SiteReviews\Tests\SubmitsReviews;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createReviews;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\interceptHttp;
use function GeminiLabs\SiteReviews\Tests\mutexLock;
use function GeminiLabs\SiteReviews\Tests\releaseMutexLock;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\restRequest;

uses(SubmitsReviews::class);

/*
 * The public REST routes — the frontend's transport for the four visitor actions,
 * beside the admin-ajax routes which still serve the same commands:
 *
 *   POST site-reviews/v1/submissions              submit-review        (RestSubmissionController)
 *   GET  site-reviews/v1/render/reviews           fetch-paged-reviews  (RestRenderController)
 *   GET  site-reviews/v1/render/reviews/<id>      approved-review and, with a
 *                                                 `verified` token, verified-review
 *
 * They serve anonymous visitors on CACHED pages, so no route requires a login, a
 * capability, or a nonce — a cached nonce is a stale nonce, and the REST API refuses a
 * stale X-WP-Nonce with a 403 before the permission callback ever runs. The only gate is
 * the submission mutex, which is the same lock the Router takes (Modules\Mutex), so a
 * parallel submission is refused whichever door it came through.
 *
 * Unlike the admin-ajax envelope, the body is the payload itself and failure travels as
 * the HTTP status: 400 validation, 404 refused review, 429 mutex.
 */

beforeEach(function () {
    resetPluginState();
    $this->setUpSubmitsReviews(); // this calls setUpAjax() too
    wp_set_current_user(0); // every route must work for a logged-out visitor
    // rest_api_init has not fired: this is a front-end request, not /wp-json.
    $GLOBALS['wp_rest_server'] = new WP_REST_Server();
    do_action('rest_api_init', $GLOBALS['wp_rest_server']);
});

afterEach(function () {
    $this->tearDownAjax();
    unset($GLOBALS['wp_rest_server']);
});

/**
 * A submission no real form would be refused: the trait's base request plus the two
 * things a hand-built one forgets — the encrypted form signature and an empty honeypot.
 * See PublicControllerTest for why each exists.
 */
function restSubmission(array $values): array
{
    $values['form_signature'] = glsr(Encryption::class)->encrypt(
        serialize(['form_id' => $values['form_id']])
    );
    $values[glsr(Honeypot::class)->hash($values['form_id'])] = '';
    return $values;
}

test('registers the public routes', function () {
    $routes = $GLOBALS['wp_rest_server']->get_routes();
    expect($routes)->toHaveKey('/site-reviews/v1/submissions')
        ->toHaveKey('/site-reviews/v1/render/reviews')
        ->toHaveKey('/site-reviews/v1/render/reviews/(?P<id>[\d]+)');
});

test('no render route asks for a login, a capability, or a nonce', function () {
    // The contract of the transport. A permission callback that asked for anything would
    // turn every cached anonymous page into a broken one.
    $routes = $GLOBALS['wp_rest_server']->get_routes();
    foreach (['/site-reviews/v1/render/reviews', '/site-reviews/v1/render/reviews/(?P<id>[\d]+)'] as $route) {
        foreach ($routes[$route] as $handler) {
            expect($handler['permission_callback'])->toBe('__return_true');
        }
    }
});

/*
 * The form submission.
 */

test('a visitor can submit a review with no login and no nonce', function () {
    releaseMutexLock();

    $response = restRequest('POST', '/site-reviews/v1/submissions', [
        glsr()->id => restSubmission($this->request([
            'content' => 'Submitted over REST.',
            'email' => 'jane@example.org',
            'name' => 'Jane',
            'rating' => 5,
            'terms' => 1,
            'title' => 'A lovely stay',
        ])),
    ]);

    expect($response->get_status())->toBe(201);
    $data = $response->get_data();
    // This shape IS the contract with the frontend JS (CreateReview::response()); the
    // admin-ajax route sends the same array, so the two doors stay interchangeable.
    expect($data)->toHaveKeys(['errors', 'html', 'message', 'redirect', 'review', 'reviews', 'summary', 'success']);
    expect($data['success'])->toBeTrue()
        ->and($data['message'])->toBe($this->messageSuccess);
});

test('a logged-in submitter keeps their identity', function () {
    // admin-ajax authenticates a logged-in submitter from their cookie alone. Over REST
    // that requires the wp_rest nonce (EnqueuePublicAssets only prints it for logged-in
    // page loads); this asserts the half the suite can reach — a submission made while
    // logged in is attributed, not anonymous.
    releaseMutexLock();
    wp_set_current_user($userId = createUser());

    $response = restRequest('POST', '/site-reviews/v1/submissions', [
        glsr()->id => restSubmission($this->request([
            'content' => 'Submitted while logged in.',
            'email' => 'jane@example.org',
            'name' => 'Jane',
            'rating' => 4,
            'terms' => 1,
            'title' => 'Attributed',
        ])),
    ]);

    expect($response->get_status())->toBe(201);
    $review = glsr_get_review($response->get_data()['review']['ID']);
    expect($review->author_id)->toBe($userId);
});

test('a visitor cannot choose who wrote the review or answer it as the owner', function () {
    // CreateReview::normalize() forces the fields a submitter must never set: the author,
    // the owner's response, the pin and the verified badge. A request that leaves out form_id
    // also leaves out the form signature, and its honeypot is the hash of an empty form_id, so
    // every validator still accepts it. The overrides must hold for that request as well.
    releaseMutexLock();
    $ownerId = createUser(['role' => 'administrator']);
    $values = $this->request([
        'author_id' => $ownerId,
        'content' => 'Submitted without a form.',
        'email' => 'jane@example.org',
        'is_pinned' => 1,
        'is_verified' => 1,
        'name' => 'Jane',
        'rating' => 5,
        'response' => 'Thank you! <a href="https://example.org/offer">Claim your reward</a>',
        'response_by' => $ownerId,
        'terms' => 1,
        'title' => 'A lovely stay',
    ]);
    unset($values['form_id']);
    $values[glsr(Honeypot::class)->hash('')] = '';

    $response = restRequest('POST', '/site-reviews/v1/submissions', [glsr()->id => $values]);

    expect($response->get_status())->toBe(201);
    $reviewId = $response->get_data()['review']['ID'];
    $review = glsr_get_review($reviewId);
    expect((int) get_post_field('post_author', $reviewId))->toBe(0)
        ->and(get_post_meta($reviewId, '_response', true))->toBe('')
        ->and(get_post_meta($reviewId, '_response_by', true))->toBe('')
        ->and($review->is_pinned)->toBeFalse()
        ->and($review->is_verified)->toBeFalse();
});

test('a visitor cannot choose the avatar or date of the review', function () {
    releaseMutexLock();
    $values = $this->request([
        'avatar' => 'https://example.org/avatar.png',
        'content' => 'Submitted without a form.',
        'date' => '2001-01-01 00:00:00',
        'date_gmt' => '2001-01-01 00:00:00',
        'email' => 'jane@example.org',
        'name' => 'Jane',
        'rating' => 5,
        'terms' => 1,
        'title' => 'A lovely stay',
    ]);
    unset($values['form_id']);
    $values[glsr(Honeypot::class)->hash('')] = '';

    $response = restRequest('POST', '/site-reviews/v1/submissions', [glsr()->id => $values]);

    expect($response->get_status())->toBe(201);
    $reviewId = $response->get_data()['review']['ID'];
    expect(glsr_get_review($reviewId)->avatar)->not->toBe('https://example.org/avatar.png')
        ->and(get_post_field('post_date', $reviewId))->not->toStartWith('2001')
        ->and(get_post_field('post_date_gmt', $reviewId))->not->toStartWith('2001');
});

test('a visitor cannot choose the type of the review', function () {
    releaseMutexLock();
    $types = glsr()->retrieveAs('array', 'review_types');
    glsr()->store('review_types', $types + ['google' => 'Google']);
    $values = $this->request([
        'content' => 'Submitted without a form.',
        'email' => 'jane@example.org',
        'name' => 'Jane',
        'rating' => 5,
        'terms' => 1,
        'title' => 'A lovely stay',
        'type' => 'google',
    ]);
    unset($values['form_id']);
    $values[glsr(Honeypot::class)->hash('')] = '';

    $response = restRequest('POST', '/site-reviews/v1/submissions', [glsr()->id => $values]);
    glsr()->store('review_types', $types);

    expect($response->get_status())->toBe(201)
        ->and(glsr_get_review($response->get_data()['review']['ID'])->type)->toBe('local');
});

test('the captcha token rides the submission, exactly as it does over admin-ajax', function () {
    // Request::inputPost() copies the widget's top-level token field into _captcha; the
    // REST controller must do the same, or every captcha-protected submission is refused.
    releaseMutexLock();
    glsr(OptionManager::class)->set('settings.forms.captcha.integration', 'turnstile');
    glsr(OptionManager::class)->set('settings.forms.captcha.usage', 'all');
    glsr(OptionManager::class)->set('settings.forms.turnstile.key', 'a-key');
    glsr(OptionManager::class)->set('settings.forms.turnstile.secret', 'a-secret');
    $requests = interceptHttp(['body' => (string) wp_json_encode(['success' => true])]);

    $response = restRequest('POST', '/site-reviews/v1/submissions', [
        glsr()->id => restSubmission($this->request([
            'content' => 'Submitted past the captcha.',
            'email' => 'jane@example.org',
            'name' => 'Jane',
            'rating' => 5,
            'terms' => 1,
            'title' => 'Challenged',
        ])),
        'cf-turnstile-response' => 'a-token-from-the-browser',
    ]);

    expect($response->get_status())->toBe(201);
    // and the service was asked about the token the browser sent (the interception
    // catches every HTTP request the pipeline makes, so select the verify call)
    $verify = array_values(array_filter(
        iterator_to_array($requests),
        fn ($request) => TurnstileValidator::API_URL === $request['url']
    ));
    expect($verify)->toHaveCount(1);
    $body = (array) $verify[0]['args']['body'];
    expect($body['response'])->toBe('a-token-from-the-browser');
});

test('a submission that fails validation is a 400 and the errors survive', function () {
    releaseMutexLock();

    $response = restRequest('POST', '/site-reviews/v1/submissions', [
        glsr()->id => $this->request([
            'content' => '', // required
            'rating' => 0,   // required
        ]),
    ]);

    expect($response->get_status())->toBe(400);
    $data = $response->get_data();
    expect($data['success'])->toBeFalse()
        ->and($data['errors'])->not->toBeEmpty();
});

test('a second submission arriving in the same moment is refused with a 429', function () {
    releaseMutexLock();

    restRequest('POST', '/site-reviews/v1/submissions', [
        glsr()->id => $this->request([]),
    ]);
    // the lock is the SAME transient the Router takes: one visitor, one lock, two doors
    expect(get_transient(mutexLock()))->not->toBeFalse();

    $second = restRequest('POST', '/site-reviews/v1/submissions', [
        glsr()->id => $this->request([]),
    ]);

    expect($second->get_status())->toBe(429);
    expect($second->get_data()['code'])->toBe('glsr_too_many_requests');
    // and the visitor-facing message stays a visitor's message
    expect($second->get_data()['message'])->toContain('could not be submitted');
});

/*
 * A route of an addon's form, built on the base controller.
 */

/**
 * The route an addon registers for a form action of its own.
 */
function registerAddonFormRoute(): void
{
    (new class extends AbstractRestController {
        public function registerRoutes(): void
        {
            register_rest_route($this->restNamespace(), '/addon/update-thing', [
                'callback' => fn (WP_REST_Request $request) => $this->respond(
                    $this->formRequest($request, 'update-thing')->toArray()
                ),
                'methods' => WP_REST_Server::CREATABLE,
                'permission_callback' => function () {
                    if (!is_user_logged_in()) {
                        return $this->refuse('forbidden', 'You cannot update this.');
                    }
                    return $this->lock('update-thing');
                },
            ]);
        }
    })->registerRoutes();
}

test('a refusal of an addon route carries a glsr_ code, which the script reads as final', function () {
    registerAddonFormRoute();

    $response = restRequest('POST', '/site-reviews/v1/addon/update-thing');

    // rest_forbidden would make the script retry over admin-ajax (FALLBACK_CODES in request.js)
    expect($response->get_status())->toBe(403);
    expect($response->get_data()['code'])->toBe('glsr_forbidden');
    expect($response->get_data()['message'])->toBe('You cannot update this.');
});

test('the route names the action of the form it receives, whatever the form says', function () {
    registerAddonFormRoute();
    wp_set_current_user(createUser());
    glsr(OptionManager::class)->set('settings.forms.captcha.integration', 'turnstile');
    glsr(OptionManager::class)->set('settings.forms.captcha.usage', 'all');
    glsr(OptionManager::class)->set('settings.forms.turnstile.key', 'a-key');
    glsr(OptionManager::class)->set('settings.forms.turnstile.secret', 'a-secret');

    $response = restRequest('POST', '/site-reviews/v1/addon/update-thing', [
        glsr()->id => ['_action' => 'submit-review', 'title' => 'Changed'],
        'cf-turnstile-response' => 'a-token-from-the-browser',
    ]);

    expect($response->get_status())->toBe(200);
    expect($response->get_data()['_action'])->toBe('update-thing');
    expect($response->get_data()['title'])->toBe('Changed');
    // the token is only read for an action that the captcha protects
    expect($response->get_data())->not->toHaveKey('_captcha');

    add_filter('site-reviews/captcha/actions', fn (array $actions) => [...$actions, 'update-thing']);
    $response = restRequest('POST', '/site-reviews/v1/addon/update-thing', [
        glsr()->id => ['title' => 'Changed'],
        'cf-turnstile-response' => 'a-token-from-the-browser',
    ]);

    expect($response->get_data()['_captcha'])->toBe('a-token-from-the-browser');
});

test('an addon route takes the lock of its action when the action is locked', function () {
    registerAddonFormRoute();
    wp_set_current_user(createUser());
    releaseMutexLock();

    restRequest('POST', '/site-reviews/v1/addon/update-thing', [glsr()->id => []]);
    expect(get_transient(mutexLock()))->toBeFalse(); // only the actions of router/mutex/actions lock

    add_filter('site-reviews/router/mutex/actions', fn (array $actions) => [...$actions, 'update-thing']);
    $first = restRequest('POST', '/site-reviews/v1/addon/update-thing', [glsr()->id => []]);
    $second = restRequest('POST', '/site-reviews/v1/addon/update-thing', [glsr()->id => []]);

    expect($first->get_status())->toBe(200);
    expect($second->get_status())->toBe(429);
    expect($second->get_data()['code'])->toBe('glsr_too_many_requests');
});

/*
 * The next page of reviews.
 */

test('the second page of reviews is fetched by a logged-out visitor', function () {
    createReviews(6);

    $response = restRequest('GET', '/site-reviews/v1/render/reviews', [
        'atts' => ['display' => 2],
        'page' => 2,
        'url' => get_permalink(createPost()),
    ]);

    expect($response->get_status())->toBe(200);
    $data = $response->get_data();
    expect($data)->toHaveKeys(['max_num_pages', 'pagination', 'reviews']);
    expect($data['max_num_pages'])->toBeGreaterThan(1);
    expect($data['reviews'])->toContain('glsr-review');
    // unwrapped, because the page already has the wrapper (see PublicControllerTest)
    expect($data['pagination'])->not->toContain('glsr-navigation');
});

test('the browser cannot smuggle an attribute the shortcode does not know', function () {
    // `atts` is whatever the page's data attribute said, and anybody can edit that; the
    // shortcode's restrict() guards this door exactly as it guards the admin-ajax one.
    createReviews(3);

    $response = restRequest('GET', '/site-reviews/v1/render/reviews', [
        'atts' => ['display' => 2, 'a_key_nobody_declared' => '<script>alert(1)</script>'],
        'page' => 1,
        'url' => get_permalink(createPost()),
    ]);

    expect($response->get_status())->toBe(200);
    expect($response->get_data()['reviews'])->toContain('glsr-review'); // rendered normally, junk ignored
});

test('a guarded attribute is dropped before the shortcode reads it, and one over the maximum is refused before the route runs', function () {
    createReviews(3);
    $url = get_permalink(createPost());
    $plain = restRequest('GET', '/site-reviews/v1/render/reviews', ['atts' => ['display' => 2], 'page' => 1, 'url' => $url]);
    $guarded = restRequest('GET', '/site-reviews/v1/render/reviews', [
        'atts' => ['display' => 2, 'fallback' => '<a href="https://x.test/">x</a>'],
        'page' => 1,
        'url' => $url,
    ]);
    $long = restRequest('GET', '/site-reviews/v1/render/reviews', [
        'atts' => ['display' => 2, 'fallback' => str_repeat('<a href="https://x.test/">x</a> ', 65536)], // 2 MB the text-html key would otherwise read
        'page' => 1,
        'url' => $url,
    ]);

    expect($guarded->get_status())->toBe(200)
        ->and($guarded->get_data()['reviews'])->toBe($plain->get_data()['reviews'])
        ->and($long->get_status())->toBe(400)
        ->and($long->get_data()['code'])->toBe('rest_invalid_param');
});

/*
 * The maximums of the public arguments (RestArgumentLimitRule): WordPress refuses a longer value with
 * its own 400 before the permission check or the route runs, and a value at the maximum reaches the route.
 */

/**
 * The arguments WordPress refused, joined by commas, or '' when the request reached the route.
 */
function refusedParams(WP_REST_Response $response): string
{
    if ('rest_invalid_param' !== ($response->get_data()['code'] ?? '')) {
        return '';
    }
    return implode(',', array_keys($response->get_data()['data']['params']));
}

test('the render routes refuse an argument over its maximum and take one at it', function () {
    createReviews(3);
    $review = createReview();
    $page = get_permalink(createPost());
    $render = fn (array $params) => restRequest('GET', '/site-reviews/v1/render/reviews', $params + ['atts' => ['display' => 2], 'page' => 1, 'url' => $page]);
    $one = fn (array $params) => restRequest('GET', "/site-reviews/v1/render/reviews/{$review->ID}", $params);
    $tooMany = array_fill_keys(array_map(fn ($n) => "a{$n}", range(1, Limits::ATTRIBUTES + 1)), 'x');

    expect(refusedParams($render(['url' => str_repeat('u', Limits::URL + 1)])))->toBe('url')
        ->and($render(['url' => str_repeat('u', Limits::URL)])->get_status())->toBe(200)
        ->and(refusedParams($render(['atts' => $tooMany])))->toBe('atts')
        ->and($render(['atts' => array_slice($tooMany, 0, Limits::ATTRIBUTES - 1, true) + ['display' => 2]])->get_status())->toBe(200)
        ->and(refusedParams($render(['atts' => ['display' => 2, 'class' => str_repeat('c', Limits::TEXT_LINE + 1)]])))->toBe('atts')
        ->and($render(['atts' => ['display' => 2, 'class' => str_repeat('c', Limits::TEXT_LINE)]])->get_status())->toBe(200)
        ->and(refusedParams($render(['atts' => ['display' => 2, 'hide' => array_fill(0, Limits::ITEMS + 1, 'date')]])))->toBe('atts')
        ->and($render(['atts' => ['display' => 2, 'hide' => array_fill(0, Limits::ITEMS, 'date')]])->get_status())->toBe(200)
        ->and(refusedParams($render(['atts' => ['display' => 2, 'hide' => ['date' => ['deep' => 'x']]]])))->toBe('atts'); // an attribute holds a scalar or a list of scalars
    expect(refusedParams($one(['form' => str_repeat('f', Limits::SLUG + 1)])))->toBe('form')
        ->and($one(['form' => str_repeat('f', Limits::SLUG)])->get_status())->toBe(200)
        ->and(refusedParams($one(['theme' => str_repeat('t', Limits::SLUG + 1)])))->toBe('theme')
        ->and(refusedParams($one(['verified' => str_repeat('v', Limits::KEY + 1)])))->toBe('verified')
        ->and($one(['verified' => str_repeat('v', Limits::KEY)])->get_data()['code'])->toBe('glsr_invalid_token'); // at the maximum the route reads it
});

test('the submission route refuses a form over its maximums and takes one at them', function () {
    releaseMutexLock();
    $submit = fn (array $fields) => restRequest('POST', '/site-reviews/v1/submissions', [glsr()->id => $fields]);
    $base = restSubmission($this->request(['content' => 'Within the maximums.', 'email' => 'jane@example.org', 'name' => 'Jane', 'rating' => 5, 'terms' => 1, 'title' => 'Fine']));
    $fields = fn (int $count) => array_fill_keys(array_map(fn ($n) => "f{$n}", range(1, $count)), 'x');
    $attributes = array_fill_keys(array_map(fn ($n) => "a{$n}", range(1, Limits::ATTRIBUTES + 1)), 'x');

    expect(refusedParams($submit($base + $fields(Limits::PROPERTIES))))->toBe(glsr()->id) // the base has fields of its own, so this is over
        ->and(refusedParams($submit(['content' => str_repeat('c', Limits::TEXT + 1)] + $base)))->toBe(glsr()->id)
        ->and(refusedParams($submit(['sizes' => array_fill(0, Limits::ITEMS + 1, 's')] + $base)))->toBe(glsr()->id)
        ->and(refusedParams($submit(['_reviews_atts' => $attributes] + $base)))->toBe(glsr()->id)
        ->and(refusedParams($submit(['_summary_atts' => ['class' => str_repeat('c', Limits::TEXT_LINE + 1)]] + $base)))->toBe(glsr()->id)
        ->and(refusedParams($submit(['_pagination_atts' => ['page' => 1, 'url' => str_repeat('u', Limits::URL + 1)]] + $base)))->toBe(glsr()->id)
        ->and($submit(['_pagination_atts' => ['page' => 1, 'url' => str_repeat('u', Limits::URL)], 'sizes' => ['s', 'm'], 'images' => [['caption' => 'One', 'file' => 'a-token']]] + $base)->get_status())->toBe(201);
    releaseMutexLock();
    $atMost = $submit(['content' => str_repeat('c', Limits::TEXT)] + $base); // at the maximum the form's own length rule answers
    expect($atMost->get_status())->toBe(400)
        ->and($atMost->get_data()['code'] ?? '')->toBe('')
        ->and($atMost->get_data()['errors'])->toHaveKey('content');
    releaseMutexLock();
    $overByOne = $submit(['email' => str_repeat('e', 101), 'name' => str_repeat('n', 251)] + $base); // the field limits are the keys' ceilings: refused, not cut
    expect($overByOne->get_status())->toBe(400)
        ->and(array_keys($overByOne->get_data()['errors']))->toEqualCanonicalizing(['email', 'name']);
});

test('the captcha token is held to its maximum once the captcha is on', function () {
    glsr(OptionManager::class)->set('settings.forms.captcha.integration', 'turnstile');
    glsr(OptionManager::class)->set('settings.forms.captcha.usage', 'all');
    glsr(OptionManager::class)->set('settings.forms.turnstile.key', 'a-key');
    glsr(OptionManager::class)->set('settings.forms.turnstile.secret', 'a-secret');
    $GLOBALS['wp_rest_server'] = new WP_REST_Server(); // the route is registered with the captcha on
    do_action('rest_api_init', $GLOBALS['wp_rest_server']);
    releaseMutexLock();
    interceptHttp(['body' => (string) wp_json_encode(['success' => true])]);
    $submit = fn (string $token) => restRequest('POST', '/site-reviews/v1/submissions', [
        glsr()->id => restSubmission($this->request(['content' => 'Challenged.', 'email' => 'jane@example.org', 'name' => 'Jane', 'rating' => 5, 'terms' => 1, 'title' => 'Fine'])),
        'cf-turnstile-response' => $token,
    ]);

    expect(refusedParams($submit(str_repeat('t', Limits::TOKEN + 1))))->toBe('cf-turnstile-response')
        ->and($submit(str_repeat('t', Limits::TOKEN))->get_status())->toBe(201);
});

/*
 * One review, by id.
 */

test('a visitor can fetch an approved review by id', function () {
    $review = createReview(['content' => 'The room was lovely.']);

    $response = restRequest('GET', "/site-reviews/v1/render/reviews/{$review->ID}");

    expect($response->get_status())->toBe(200);
    $data = $response->get_data();
    expect($data['review'])->toContain('The room was lovely.')
        ->and($data)->toHaveKey('attributes')
        ->and($data)->not->toHaveKey('message'); // the message belongs to verification
});

test('a review awaiting moderation is not handed to anybody who asks for it', function () {
    // Same refusal as the admin-ajax route: without it, anybody could read the site's
    // moderation queue by counting upwards.
    $pending = createReview(['content' => 'Held back for a reason.', 'is_approved' => false]);

    $response = restRequest('GET', "/site-reviews/v1/render/reviews/{$pending->ID}");

    expect($response->get_status())->toBe(404);
    expect(wp_json_encode($response->get_data()))->not->toContain('Held back for a reason.');
});

test('an id that is not a review at all is refused', function () {
    $response = restRequest('GET', '/site-reviews/v1/render/reviews/'.createPost());

    expect($response->get_status())->toBe(404);
    expect($response->get_data()['code'])->toBe('glsr_review_not_found');
});

/*
 * The verification redirect.
 */

test('the verification redirect can fetch the review with its token', function () {
    $review = createReview(['content' => 'Verified content.']);
    $token = glsr(Encryption::class)->encrypt("verified:{$review->ID}");

    $response = restRequest('GET', "/site-reviews/v1/render/reviews/{$review->ID}", [
        'verified' => $token,
    ]);

    expect($response->get_status())->toBe(200);
    expect($response->get_data()['message'])->toContain('has been verified');
});

test('a verified review still awaiting approval says so, and is reachable only by its token', function () {
    // The token outranks is_approved: the person who owns the review may see it pending;
    // without the token the same review is a 404 (asserted above).
    $pending = createReview(['content' => 'Verified but pending.', 'is_approved' => false]);
    $token = glsr(Encryption::class)->encrypt("verified:{$pending->ID}");

    $response = restRequest('GET', "/site-reviews/v1/render/reviews/{$pending->ID}", [
        'verified' => $token,
    ]);

    expect($response->get_status())->toBe(200);
    expect($response->get_data()['message'])->toContain('awaiting approval');
});

test('a token for a different review opens nothing', function () {
    $review = createReview();
    $other = createReview();
    $token = glsr(Encryption::class)->encrypt("verified:{$other->ID}");

    $response = restRequest('GET', "/site-reviews/v1/render/reviews/{$review->ID}", [
        'verified' => $token,
    ]);

    expect($response->get_status())->toBe(400);
    expect($response->get_data()['code'])->toBe('glsr_invalid_token');
});

test('a token made for another purpose opens nothing', function () {
    $review = createReview();
    $token = glsr(Encryption::class)->encrypt($review->ID); // the ID alone, as any other encrypted value holds it

    $response = restRequest('GET', "/site-reviews/v1/render/reviews/{$review->ID}", [
        'verified' => $token,
    ]);

    expect($response->get_status())->toBe(400);
    expect($response->get_data()['code'])->toBe('glsr_invalid_token');
});

test('a tampered token opens nothing', function () {
    $review = createReview();
    $token = glsr(Encryption::class)->encrypt($review->ID);

    $response = restRequest('GET', "/site-reviews/v1/render/reviews/{$review->ID}", [
        'verified' => 'tampered'.$token,
    ]);

    expect($response->get_status())->toBe(400);
    expect($response->get_data()['code'])->toBe('glsr_invalid_token');
});

/*
 * The same routes over admin-ajax (RestController::ajaxResponse), for a site where the
 * REST API cannot be reached.
 */

function restOverAjax(array $post): \WP_REST_Response
{
    return glsr(RestController::class)->ajaxResponse($post + [
        'action' => glsr()->prefix.'rest_request',
    ]);
}

test('the next page of reviews is the same over admin-ajax as over the REST API', function () {
    createReviews(6);
    $params = [
        'atts' => ['display' => 2],
        'page' => 2,
        'url' => get_permalink(createPost()),
    ];

    $rest = restRequest('GET', '/site-reviews/v1/render/reviews', $params);
    $ajax = restOverAjax([
        '_rest_method' => 'GET',
        '_rest_path' => 'render/reviews',
        '_rest_query' => http_build_query($params), // what the script reads from the REST URL it built
    ]);

    expect($ajax->get_status())->toBe(200);
    expect($ajax->get_data())->toBe($rest->get_data());
    expect($ajax->get_data()['max_num_pages'])->toBeGreaterThan(1);
});

test('a site that refuses the REST API to visitors still answers over admin-ajax', function () {
    // Most plugins that disable the REST API do it on rest_authentication_errors, which
    // WordPress asks only when it serves /wp-json, not when a route is dispatched in PHP.
    createReviews(2);
    add_filter('rest_authentication_errors', fn () => new WP_Error('rest_disabled', 'No.', ['status' => 403]));

    expect(is_wp_error(rest_get_server()->check_authentication()))->toBeTrue();
    expect(restOverAjax(['_rest_path' => 'render/reviews'])->get_status())->toBe(200);
});

test('a site that refuses the REST API refuses a route of WordPress over admin-ajax too', function () {
    // The plugin's own routes answer so the page works; a route of WordPress would otherwise reach,
    // through this action, a user the site has shut out of /wp-json.
    wp_set_current_user(createUser(['role' => 'administrator']));
    add_filter('rest_authentication_errors', fn () => new WP_Error('rest_disabled', 'No.', ['status' => 403]));

    $me = restOverAjax(['_rest_nonce' => wp_create_nonce('wp_rest'), '_rest_path' => '/wp/v2/users/me']);

    expect($me->get_status())->toBe(403)
        ->and($me->get_data()['code'])->toBe('rest_disabled');
});

test('only the users/me route of WordPress runs over admin-ajax, and only for a logged-in user', function () {
    // A site that blocks /wp-json at the server must not be read through this action: the users
    // list first of all.
    $visitor = restOverAjax(['_rest_path' => '/wp/v2/users/me']);
    expect($visitor->get_status())->toBe(401)
        ->and($visitor->get_data()['code'])->toBe('rest_not_logged_in');

    wp_set_current_user(createUser(['role' => 'administrator']));
    $nonce = wp_create_nonce('wp_rest'); // without it the tunnel treats the request as a visitor's, as REST does
    $users = restOverAjax(['_rest_nonce' => $nonce, '_rest_path' => '/wp/v2/users']);
    expect($users->get_status())->toBe(404)
        ->and($users->get_data()['code'])->toBe('rest_no_route');

    $me = restOverAjax(['_rest_nonce' => $nonce, '_rest_path' => '/wp/v2/users/me']);
    expect($me->get_status())->toBe(200)
        ->and($me->get_data()['id'])->toBe(get_current_user_id());
});

test('a visitor can submit a review over admin-ajax', function () {
    releaseMutexLock();

    $response = restOverAjax([
        '_rest_method' => 'POST',
        '_rest_path' => 'submissions',
        glsr()->id => restSubmission($this->request([
            'content' => 'Submitted over admin-ajax.',
            'email' => 'jane@example.org',
            'name' => 'Jane',
            'rating' => 5,
            'terms' => 1,
            'title' => 'A lovely stay',
        ])),
    ]);

    expect($response->get_status())->toBe(201);
    expect($response->get_data()['success'])->toBeTrue();
    // the fields that describe the request are not handed to the route
    expect(glsr_get_review($response->get_data()['review']['ID'])->title)->toBe('A lovely stay');
});

test('a JSON body travels over admin-ajax as the body of the route', function () {
    releaseMutexLock();

    $response = restOverAjax([
        '_rest_body' => wp_json_encode([
            glsr()->id => restSubmission($this->request([
                'content' => 'Submitted as JSON over admin-ajax.',
                'email' => 'jane@example.org',
                'name' => 'Jane',
                'rating' => 5,
                'terms' => 1,
                'title' => 'A JSON stay',
            ])),
        ]),
        '_rest_method' => 'POST',
        '_rest_path' => 'submissions',
    ]);

    expect($response->get_status())->toBe(201);
    expect(glsr_get_review($response->get_data()['review']['ID'])->title)->toBe('A JSON stay');
});

test('over admin-ajax the login cookie alone does not sign the review', function () {
    // admin-ajax trusts the cookie; the REST API also asks for the wp_rest nonce.
    releaseMutexLock();
    wp_set_current_user(createUser());

    $response = restOverAjax([
        '_rest_method' => 'POST',
        '_rest_path' => 'submissions',
        glsr()->id => restSubmission($this->request([
            'content' => 'No nonce.',
            'email' => 'jane@example.org',
            'name' => 'Jane',
            'rating' => 4,
            'terms' => 1,
            'title' => 'Anonymous',
        ])),
    ]);

    expect($response->get_status())->toBe(201);
    expect(glsr_get_review($response->get_data()['review']['ID'])->author_id)->toBe(0);
});

test('over admin-ajax a logged-in submitter with the nonce keeps their identity', function () {
    releaseMutexLock();
    wp_set_current_user($userId = createUser());

    $response = restOverAjax([
        '_rest_method' => 'POST',
        '_rest_nonce' => wp_create_nonce('wp_rest'),
        '_rest_path' => 'submissions',
        glsr()->id => restSubmission($this->request([
            'content' => 'With the nonce.',
            'email' => 'jane@example.org',
            'name' => 'Jane',
            'rating' => 4,
            'terms' => 1,
            'title' => 'Attributed',
        ])),
    ]);

    expect($response->get_status())->toBe(201);
    expect(glsr_get_review($response->get_data()['review']['ID'])->author_id)->toBe($userId);
});

test('over admin-ajax a wrong nonce is refused with the code the script refreshes on', function () {
    wp_set_current_user(createUser());

    $response = restOverAjax([
        '_rest_nonce' => 'expired',
        '_rest_path' => 'render/reviews',
    ]);

    expect($response->get_status())->toBe(403);
    expect($response->get_data()['code'])->toBe('rest_cookie_invalid_nonce');
});

test('admin-ajax reaches no route outside the plugin', function () {
    // The route is matched as a string inside site-reviews/v1, so a path that climbs out of it matches nothing.
    wp_set_current_user(createUser(['role' => 'administrator']));
    $nonce = wp_create_nonce('wp_rest');

    foreach (['../../wp/v2/users', '..%2F..%2Fwp%2Fv2%2Fusers', ''] as $path) {
        $response = restOverAjax([
            '_rest_nonce' => $nonce,
            '_rest_path' => $path,
        ]);
        expect($response->get_status())->toBe(404);
        expect($response->get_data()['code'])->toBe('rest_no_route');
    }
});

test('a path from the REST root reaches a route of WordPress over admin-ajax, with its own permission check', function () {
    wp_set_current_user($userId = createUser(['role' => 'administrator']));

    $me = restOverAjax([
        '_rest_nonce' => wp_create_nonce('wp_rest'),
        '_rest_path' => '/wp/v2/users/me',
    ]);
    expect($me->get_status())->toBe(200);
    expect($me->get_data()['id'])->toBe($userId);

    $visitor = restOverAjax(['_rest_path' => '/wp/v2/users/me']); // no nonce: the request runs as a visitor
    expect($visitor->get_status())->toBe(401);
    expect($visitor->get_data()['code'])->toBe('rest_not_logged_in');
});

test('the admin-ajax action sends the body and the status of the route', function () {
    $review = createReview();
    $_POST = [
        'action' => glsr()->prefix.'rest_request',
        '_rest_method' => 'GET',
        '_rest_path' => "render/reviews/{$review->ID}",
    ];

    $json = $this->jsonSentBy(fn () => glsr(RestController::class)->dispatchAjaxRequest());

    expect($json)->toHaveKeys(['attributes', 'review']);
    expect(has_action('wp_ajax_'.glsr()->prefix.'rest_request'))->toBeTrue()
        ->and(has_action('wp_ajax_nopriv_'.glsr()->prefix.'rest_request'))->toBeTrue();
    $_POST = [];
});

test('the render/reviews response passes through a filter with the reviews html', function () {
    createReviews(2);
    $seen = null;
    $filter = function (array $response, $html, WP_REST_Request $request) use (&$seen) {
        $seen = $html;
        $response['status'] = 'filtered';
        return $response;
    };
    add_filter('site-reviews/rest-api/render/reviews', $filter, 10, 3);
    try {
        $response = restRequest('GET', '/site-reviews/v1/render/reviews', ['atts' => [], 'page' => 1]);
    } finally {
        remove_filter('site-reviews/rest-api/render/reviews', $filter, 10);
    }
    expect($response->get_status())->toBe(200)
        ->and($response->get_data()['status'])->toBe('filtered')
        ->and($response->get_data())->toHaveKeys(['max_num_pages', 'pagination', 'reviews'])
        ->and($seen)->toBeInstanceOf(GeminiLabs\SiteReviews\Modules\Html\ReviewsHtml::class);
});
