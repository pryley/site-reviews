<?php

use GeminiLabs\SiteReviews\Commands\FetchPagedReviews;
use GeminiLabs\SiteReviews\Compat\Controllers\AjaxController;
use GeminiLabs\SiteReviews\Controllers\PublicController;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Defaults\AdditionalFieldsDefaults;
use GeminiLabs\SiteReviews\Helpers\Url;
use GeminiLabs\SiteReviews\Modules\Encryption;
use GeminiLabs\SiteReviews\Modules\Honeypot;
use GeminiLabs\SiteReviews\Modules\Html\ReviewForm;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Shortcodes\SiteReviewsShortcode;
use GeminiLabs\SiteReviews\Tests\InteractsWithAjax;
use GeminiLabs\SiteReviews\Tests\InteractsWithExits;
use GeminiLabs\SiteReviews\Tests\SubmitsReviews;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createReviews;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

uses(InteractsWithAjax::class, InteractsWithExits::class, SubmitsReviews::class);

/*
 * The front end: the routes a VISITOR can reach, and the schema in the footer.
 *
 * Everything runs for logged-out people on someone else's site, and most routes are unguarded
 * — no nonce, since a page cache would serve a stale one. So each route decides what it will hand
 * out, and the interesting assertions are about what they REFUSE:
 *
 *   approved-review      hands back one review's HTML by id to anybody. It must refuse a PENDING
 *                        review, or a moderation queue is readable by anyone who can count.
 *   fetch-paged-reviews  page 2 of a list, rebuilt from attributes the BROWSER sent — the only
 *                        reason the shortcode's restrict() matters.
 *   submit-review        the form post. Redirects on success; on failure does NOT, because the
 *                        errors must survive to be printed.
 *   submitted            the page a no-javascript submission redirects back to. The encrypted
 *                        token in the URL is what carries "your review went through" across the
 *                        redirect, because the session dies with the request that set it.
 *
 * The schema is the JSON-LD Google reads, printed in the footer unless an SEO plugin owns it —
 * printing two is worse than none.
 */

beforeEach(function () {
    resetPluginState();
    $this->setUpSubmitsReviews(); // this calls setUpAjax() too
});

/**
 * The paged-reviews request the browser actually sends.
 *
 * `url` is the page the reviews are on, and the pagination links are built from it. The
 * javascript always sends it; a request without it is covered by its own test below.
 */
function pagedRequest(array $atts, int $page = 1): Request
{
    return new Request([
        'atts' => $atts,
        'page' => $page,
        'url' => get_permalink(createPost()),
    ]);
}

afterEach(fn () => $this->tearDownAjax());

/*
 * One review, by id.
 */

test('a visitor can fetch an approved review', function () {
    // This is what the "your review has been posted" javascript calls to slot the review into the
    // page without a reload.
    $review = createReview(['content' => 'The room was lovely.']);

    $response = $this->jsonSentBy(fn () => glsr(AjaxController::class)->approvedReviewAjax(
        new Request(['review_id' => $review->ID])
    ));

    expect($response['success'])->toBeTrue()
        ->and($response['data']['review'])->toContain('The room was lovely.')
        ->and($response['data'])->toHaveKey('attributes');
});

test('a review awaiting moderation is not handed to anybody who asks for it', function () {
    // THE assertion of this file. The route takes an id and no nonce. Without the is_approved
    // check, anybody could read a site's entire moderation queue by counting upwards — including
    // the reviews the owner is holding back precisely because they do not want them seen.
    $pending = createReview(['content' => 'Held back for a reason.', 'is_approved' => false]);

    $response = $this->jsonSentBy(fn () => glsr(AjaxController::class)->approvedReviewAjax(
        new Request(['review_id' => $pending->ID])
    ));

    expect($response['success'])->toBeFalse();
    expect(wp_json_encode($response))->not->toContain('Held back for a reason.');
});

test('an id that is not a review at all is refused', function () {
    // A page, a post, an attachment, or nothing — the id comes from the browser.
    $response = $this->jsonSentBy(fn () => glsr(AjaxController::class)->approvedReviewAjax(
        new Request(['review_id' => createPost()])
    ));

    expect($response['success'])->toBeFalse();
});

/*
 * The next page of reviews.
 */

test('the second page of reviews is fetched without reloading the page', function () {
    createReviews(6);
    $reviewIds = function (string $html): array {
        preg_match_all('/id="review-(\d+)"/', $html, $matches);
        return $matches[1];
    };

    $firstPage = $this->jsonSentBy(fn () => glsr(AjaxController::class)->fetchPagedReviewsAjax(
        pagedRequest(['display' => 2], 1)
    ));
    $response = $this->jsonSentBy(fn () => glsr(AjaxController::class)->fetchPagedReviewsAjax(
        pagedRequest(['display' => 2], 2)
    ));

    // The requested page number reaches the query, so page 2 holds two reviews that page 1 does not.
    $secondPageIds = $reviewIds($response['data']['reviews']);
    expect($response['success'])->toBeTrue()
        ->and($response['data'])->toHaveKeys(['max_num_pages', 'pagination', 'reviews'])
        ->and($response['data']['max_num_pages'])->toBeGreaterThan(1)
        ->and($secondPageIds)->toHaveCount(2)
        ->and(array_intersect($secondPageIds, $reviewIds($firstPage['data']['reviews'])))->toBe([]);
});

test('a paged request without a url still answers, with links to the home page', function () {
    // Arguments returns NULL for a key that is not there, and Url::path() takes a string. The
    // route is public and takes no nonce, so the missing url came from a crafted request; it
    // used to throw a TypeError that HookProxy logged, and the sender got a bare "0".
    createReviews(6);

    $response = $this->jsonSentBy(fn () => glsr(AjaxController::class)->fetchPagedReviewsAjax(
        new Request(['atts' => ['display' => 2], 'page' => 2])
    ));

    expect($response['success'])->toBeTrue()
        ->and($response['data']['reviews'])->not->toBeEmpty()
        ->and($response['data']['pagination'])->toContain(Url::home());
});

test('the pagination it returns is unwrapped, because the page already has the wrapper', function () {
    // getPagination(false). The javascript replaces the INSIDE of the existing pagination element;
    // sending the wrapper back would nest a second one inside it on every page change.
    createReviews(6);

    $response = $this->jsonSentBy(fn () => glsr(AjaxController::class)->fetchPagedReviewsAjax(
        pagedRequest(['display' => 2], 2)
    ));

    expect($response['data']['pagination'])->not->toContain('glsr-navigation');
});

test('the paged-reviews command answers empty before it has run', function () {
    // Both transports call response() after handle(); the guard keeps a not-yet-run
    // command from a null-property fatal all the same.
    expect((new FetchPagedReviews(pagedRequest([])))->response())->toBe([]);
});

test('a paged request cannot set the text shown when there are no reviews', function () {
    $response = $this->jsonSentBy(fn () => glsr(PublicController::class)->fetchPagedReviewsAjax(
        pagedRequest(['fallback' => 'Sent by the browser'])
    ));

    expect($response['success'])->toBeTrue()
        ->and($response['data']['reviews'])->not->toContain('Sent by the browser');
});

test('the browser cannot smuggle an attribute the shortcode does not know', function () {
    // `atts` comes from the BROWSER — it is whatever the page's data attribute said, and anybody
    // can edit that. It is fed straight into the shortcode, so the shortcode's own restrict() is
    // the only thing between a visitor and the query. What is NOT asserted here is script
    // injection into the response: the unwrapped ajax reply embeds no atts at all, so an
    // alert(1) assertion was guarding a sink the value cannot reach even with restrict()
    // removed (shortcode_atts() drops unknown keys independently). The observable is that the
    // junk is ignored and the request renders normally.
    createReviews(3);

    $response = $this->jsonSentBy(fn () => glsr(AjaxController::class)->fetchPagedReviewsAjax(
        pagedRequest(['display' => 2, 'a_key_nobody_declared' => '<script>alert(1)</script>'])
    ));

    expect($response['success'])->toBeTrue();
    expect($response['data']['reviews'])->toContain('glsr-review'); // rendered normally, junk ignored
});

/*
 * Submitting the form without javascript.
 */

test('a review submitted by a plain form post redirects back to the page it came from', function () {
    // The no-javascript path. A redirect is what stops a refresh from posting the review twice.
    // A submission that is refused proves nothing about the redirect, so this one is REAL — which
    // means satisfying the two things a hand-built request forgets:
    //
    //   terms            the default settings require them, and the trait's template leaves the
    //                    field blank on purpose so that every test says whether it accepted.
    //   form_signature   the form ships an encrypted, serialized copy of the fields it was
    //                    rendered with, and SignatureValidator refuses any submission whose posted
    //                    values disagree with it. That is what stops a bot from posting a form it
    //                    never loaded. It is built here the way the form builds it, rather than
    //                    filtered out of the validator list, because a redirect test that skipped
    //                    the signature check would be testing a submission no real form can make.
    $values = $this->request([
        'content' => 'Submitted without javascript.',
        'email' => 'jane@example.org',
        'name' => 'Jane',
        'rating' => 5,
        'terms' => 1,
        'title' => 'A lovely stay',
    ]);
    //   honeypot         a hidden text field whose NAME is a hash of the form_id, which must be
    //                    present and empty. A bot that fills every input it finds fills this one
    //                    too; a bot that posts a payload it made up does not send it at all — and
    //                    `isset() && empty()` catches both.
    $values['form_signature'] = glsr(Encryption::class)->encrypt(
        serialize(['form_id' => $values['form_id']])
    );
    $values[glsr(Honeypot::class)->hash($values['form_id'])] = '';
    $request = new Request($values);

    $location = $this->expectsRedirectAndExit(
        fn () => glsr(PublicController::class)->submitReview($request)
    );

    expect($location)->not->toBeEmpty();
});

test('a visitor cannot choose who wrote the review or answer it as the owner over admin-ajax', function () {
    // The same request as the REST test in RestPublicApiTest, through the other door. The
    // router asks a logged-out visitor for no nonce, so only CreateReview::normalize() stands
    // between this request and the protected fields.
    wp_set_current_user(0);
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

    $response = $this->assertJsonSuccess($values);

    $reviewId = (int) $response->data->review->ID;
    $review = glsr_get_review($reviewId);
    expect((int) get_post_field('post_author', $reviewId))->toBe(0)
        ->and(get_post_meta($reviewId, '_response', true))->toBe('')
        ->and(get_post_meta($reviewId, '_response_by', true))->toBe('')
        ->and($review->is_pinned)->toBeFalse()
        ->and($review->is_verified)->toBeFalse();
});

test('a visitor cannot set any of the additional fields of a review over admin-ajax', function () {
    wp_set_current_user(0);
    $additional = [
        'geolocation' => ['city' => 'Nowhere'],
        'response' => 'Thank you!',
        'response_by' => createUser(['role' => 'administrator']),
        'verified' => 1,
        'verified_on' => 1700000000,
        'verified_requested' => 1,
    ];
    // A field added to AdditionalFieldsDefaults needs a value here and a reset in CreateReview::normalize().
    expect(array_keys($additional))->toBe(array_keys(glsr(AdditionalFieldsDefaults::class)->defaults()));
    $values = $this->request($additional + [
        'content' => 'Submitted without a form.',
        'email' => 'jane@example.org',
        'name' => 'Jane',
        'rating' => 5,
        'terms' => 1,
        'title' => 'A lovely stay',
    ]);
    unset($values['form_id']);
    $values[glsr(Honeypot::class)->hash('')] = '';

    $response = $this->assertJsonSuccess($values);

    $reviewId = (int) $response->data->review->ID;
    foreach (array_keys($additional) as $key) {
        expect(get_post_meta($reviewId, "_{$key}", true))->toBe('', "the {$key} field");
    }
});

test('the rendered form submits through the field names a browser reads from it', function () {
    wp_set_current_user(0);
    $html = do_shortcode('[site_reviews_form]');
    $processor = new WP_HTML_Tag_Processor($html);
    $values = [];
    while ($processor->next_tag()) {
        $name = (string) $processor->get_attribute('name');
        if (!str_starts_with($name, glsr()->id.'[') || 'INPUT' !== $processor->get_tag()) {
            continue;
        }
        if (!in_array($processor->get_attribute('type'), ['checkbox', 'radio'])) {
            $values[substr($name, strlen(glsr()->id) + 1, -1)] = (string) $processor->get_attribute('value');
        }
    }
    expect($html)->not->toContain('name="site-reviews[')
        ->and($values)->toHaveKeys(['_action', 'form_id', 'form_signature']);

    $response = $this->assertJsonSuccess(array_replace($values, [
        'content' => 'A rendered form, read like a browser reads it.',
        'email' => 'jane@example.org',
        'name' => 'Jane',
        'rating' => 5,
        'terms' => 1,
        'title' => 'Through the rendered names',
    ]));

    expect(glsr_get_review((int) $response->data->review->ID)->title)->toBe('Through the rendered names');
});

test('a form with fields that share a name submits the values it was rendered with', function () {
    wp_set_current_user(0);
    $first = createPost();
    $second = createPost();
    $third = createPost();
    add_filter('site-reviews/review-form/fields/all', function (array $fields) use ($first, $second, $third) {
        foreach ($fields as $field) {
            if ('assigned_posts' !== $field->original_name) {
                continue;
            }
            $other = clone $field;
            $field->name .= '[]';
            $field->value = (string) $first;
            $other->name .= '[]';
            $other->value = "{$second},{$third}";
            $fields[] = $other;
            break;
        }
        return $fields;
    });
    $processor = new WP_HTML_Tag_Processor(do_shortcode('[site_reviews_form]'));
    $pairs = [];
    while ($processor->next_tag()) {
        $name = (string) $processor->get_attribute('name');
        if (!str_starts_with($name, glsr()->id.'[') || 'INPUT' !== $processor->get_tag()) {
            continue;
        }
        if (!in_array($processor->get_attribute('type'), ['checkbox', 'radio'])) {
            $pairs[] = urlencode($name).'='.urlencode((string) $processor->get_attribute('value'));
        }
    }
    parse_str(implode('&', $pairs), $posted); // as PHP reads the request
    $values = $posted[glsr()->id];
    expect($values['assigned_posts'])->toBe([(string) $first, "{$second},{$third}"]);

    $response = $this->assertJsonSuccess(array_replace($values, [
        'content' => 'A form with two fields of one name.',
        'email' => 'jane@example.org',
        'name' => 'Jane',
        'rating' => 5,
        'terms' => 1,
        'title' => 'Through two fields',
    ]));

    expect(glsr_get_review((int) $response->data->review->ID)->assigned_posts)
        ->toEqualCanonicalizing([$first, $second, $third]);
});

test('a visitor cannot choose the avatar or date of the review over admin-ajax', function () {
    wp_set_current_user(0);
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

    $response = $this->assertJsonSuccess($values);

    $reviewId = (int) $response->data->review->ID;
    expect(glsr_get_review($reviewId)->avatar)->not->toBe('https://example.org/avatar.png')
        ->and(get_post_field('post_date', $reviewId))->not->toStartWith('2001')
        ->and(get_post_field('post_date_gmt', $reviewId))->not->toStartWith('2001');
});

test('a visitor cannot choose the type of the review over admin-ajax', function () {
    wp_set_current_user(0);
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

    $response = $this->assertJsonSuccess($values);
    glsr()->store('review_types', $types);

    expect(glsr_get_review((int) $response->data->review->ID)->type)->toBe('local');
});

/**
 * A submission built the way the redirect test above explains: signed, with an
 * empty honeypot field, so no validator refuses it.
 */
function signedSubmission(array $values): Request
{
    $values['form_signature'] = glsr(Encryption::class)->encrypt(
        serialize(['form_id' => $values['form_id']])
    );
    $values[glsr(Honeypot::class)->hash($values['form_id'])] = '';
    return new Request($values);
}

test('the page the redirect lands on says the review was submitted', function () {
    // The other half of the no-javascript path, end to end. The success message lives in the
    // session, and the session is a plain array that dies with the request — so on its own, the
    // redirect would land on a silent page and the person would not know their review went
    // through. The redirect therefore carries an encrypted `submitted` token in the URL; the
    // router decrypts it on the landing request, the route below puts the message back in the
    // session, and the re-rendered form prints what the javascript would have shown.
    $request = signedSubmission($this->request([
        'content' => 'Submitted without javascript.',
        'email' => 'jane@example.org',
        'name' => 'Jane',
        'rating' => 5,
        'terms' => 1,
        'title' => 'A lovely stay',
    ]));

    $location = $this->expectsRedirectAndExit(
        fn () => glsr(PublicController::class)->submitReview($request)
    );

    // What the router does with the landing URL: decrypt the token into an action and its data.
    parse_str((string) parse_url($location, \PHP_URL_QUERY), $query);
    $decrypted = glsr(Encryption::class)->decryptRequest((string) ($query[glsr()->prefix] ?? ''));
    expect($decrypted['action'] ?? '')->toBe('submitted');

    glsr(PublicController::class)->submittedReview(new Request($decrypted));

    expect((new ReviewForm())->build())
        ->toContain('has been submitted')
        ->toContain('glsr-form-success');
});

test('a moderated review says it is pending, rather than claiming to be live', function () {
    // The same distinction the verification email makes: a site that moderates reviews must not
    // tell somebody their review is published when it is not.
    $review = createReview(['is_approved' => false]);

    glsr(PublicController::class)->submittedReview(new Request([
        'data' => [$review->ID, time()],
    ]));

    expect(glsr()->sessionGet('form_message'))->toContain('pending approval');
});

test('a stale submitted token does not greet every later visit with the message', function () {
    // The token rides in the URL, and URLs get bookmarked, shared and page-cached. Five minutes
    // covers the redirect; after that the token is dead and the page renders as normal.
    $review = createReview();

    glsr(PublicController::class)->submittedReview(new Request([
        'data' => [$review->ID, time() - (6 * \MINUTE_IN_SECONDS)],
    ]));

    expect(glsr()->sessionGet('form_message'))->toBe('');
});

test('a submitted token for a review that is gone does nothing', function () {
    // Deleted between the redirect and the landing, or a token forged from nothing — either way
    // the page renders as normal rather than thanking somebody for a review that is not there.
    glsr(PublicController::class)->submittedReview(new Request([
        'data' => [999999, time()],
    ]));

    expect(glsr()->sessionGet('form_message'))->toBe('');
});

test('a submission that fails does NOT redirect, because the errors have to survive', function () {
    // A redirect would throw the validation errors away and hand the person back an empty form
    // with no explanation — and they would have to type it all again to find out what was wrong.
    $this->interceptExits();

    glsr(PublicController::class)->submitReview(new Request($this->request([
        'content' => '', // required
        'rating' => 0,   // required
    ])));

    expect(true)->toBeTrue(); // it RETURNED — no WpRedirectException was thrown
    expect(glsr()->sessionGet('form_errors'))->not->toBeEmpty();
});

/*
 * The schema in the footer.
 */

test('the schema is printed for google', function () {
    // The footer does not GENERATE the schema, it prints what the page collected: a reviews
    // shortcode with `schema` on stores it, and this is what puts it on the page. A footer hook
    // that printed on a page with no reviews block would describe a page that does not exist.
    createReview(['rating' => 5]);
    glsr(OptionManager::class)->set('settings.schema.integration.plugin', '');
    glsr(SiteReviewsShortcode::class)->build(['schema' => true]);

    ob_start();
    glsr(PublicController::class)->renderSchema();

    expect((string) ob_get_clean())->toContain('application/ld+json');
});

test('and is not printed when an SEO plugin has been told to own it', function () {
    // Two JSON-LD blocks describing the same page is worse than none: Google picks one, and which
    // one it picks is not up to the site owner.
    createReview(['rating' => 5]);
    glsr(SiteReviewsShortcode::class)->build(['schema' => true]);
    glsr(OptionManager::class)->set('settings.schema.integration.plugin', 'yoast');

    ob_start();
    glsr(PublicController::class)->renderSchema();

    expect((string) ob_get_clean())->toBe('');
});

/*
 * The style layer.
 */

test('a view is routed through the style the site chose', function () {
    // Every template the plugin renders passes through here, so that a site using Bootstrap gets
    // Bootstrap's markup rather than the plugin's own.
    expect(glsr(PublicController::class)->filterRenderView('templates/review'))
        ->toBeString()
        ->not->toBeEmpty();
});
