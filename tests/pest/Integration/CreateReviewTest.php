<?php

use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Helpers\Url;
use GeminiLabs\SiteReviews\Request;

use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The command behind a review submission — the full happy path is exercised through the public
 * controller and the validation suite. What is pinned here are the corners those do not reach: the
 * glsr_create_review validation failure, the empty-referer fallback, and the two "reload" helpers
 * that hand the ajax response fresh shortcode HTML once an approved review has been created.
 */

beforeEach(function () {
    resetPluginState();
    wp_set_current_user(createUser(['role' => 'administrator']));
});

test('validateRequest rejects a submission that fails validation', function () {
    // glsr_create_review validates through validateRequest() rather than validateForm(); an empty
    // submission fails its required fields and is logged and refused.
    $command = new CreateReview(new Request([
        'content' => '', 'email' => '', 'name' => '', 'rating' => '', 'title' => '', 'form_id' => 'test-form',
    ]));

    expect($command->validateRequest())->toBeFalse();
});

test('the referer falls back to the site home when the form carried none', function () {
    // referer() prefers an explicit redirect, then the form's referer; with neither it logs the
    // empty referer and sends the visitor to the home page rather than nowhere.
    $command = new CreateReview(new Request(['content' => 'Fine', 'rating' => '4']));
    $command->referer = '';  // the form carried no referer
    $command->post_id = 0;   // …and there is no redirect_to meta to find

    expect($command->referer())->toBe(Url::home());
});

test('the referer is a redirect URL, kept as typed whatever its query holds', function () {
    foreach (['/shop/?lang=ar&ltr=1&region=eu', '/?q=caf%C3%A9&x=%3Cb%3E', '/page/?a=1&amp;b=2'] as $referer) {
        $command = new CreateReview(new Request(['content' => 'Fine', 'rating' => '4', 'referer' => $referer]));
        expect($command->referer)->toBe(html_entity_decode($referer, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $referer) // the value as a browser sent it
            ->and($command->referer())->toStartWith((string) parse_url($referer, PHP_URL_PATH)); // today's redirect
    }
    $command = new CreateReview(new Request(['content' => 'Fine', 'rating' => '4', 'referer' => 'https://shop.test/?a=1&lti_id=5']));
    expect($command->referer)->toBe('https://shop.test/?a=1&lti_id=5')
        ->and($command->referer())->toBe('https://shop.test/?a=1&lti_id=5'); // today's redirect, with its query as typed
});

test('an approved review reloads the reviews shortcode for the ajax response', function () {
    // When the submission form sits inside a reviews shortcode, an approved review reloads that
    // shortcode's HTML so the page can drop the new review in without a refresh. A reload that
    // silently came back empty is exactly the regression, so the content must be IN it.
    $review = createReview(['content' => 'Reloaded into the page without a refresh.']);
    $command = new CreateReview(new Request(['_reviews_atts' => ['pagination' => 'ajax']]));
    (function () {
        $this->review->is_approved = true; // as it is once an approved review is created
        $this->validation->set('failed', false);
    })->call($command);

    expect($command->reloadedReviews())->toContain('glsr-reviews')
        ->toContain('Reloaded into the page without a refresh.')
        ->toContain('id="review-'.$review->ID.'"');
});

test('a rejected submission answers no html, no reviews and no summary, whatever the request asked to reload', function () {
    createReview(['rating' => 5]);
    $command = new CreateReview(new Request([
        'content' => '', 'email' => '', 'name' => '', 'rating' => '', 'title' => '', 'form_id' => 'test-form',
        '_reviews_atts' => ['pagination' => 'ajax'],
        '_summary_atts' => ['rating' => 'this'],
    ]));
    $command->handle();

    expect($command->successful())->toBeFalse()
        ->and($command->response())->toMatchArray(['html' => '', 'reviews' => '', 'summary' => '']);
});

test('a guarded attribute in the reload request is dropped before the shortcode reads it', function () {
    $review = createReview(['content' => 'Reloaded.']);
    $command = new CreateReview(new Request([
        '_reviews_atts' => ['pagination' => 'ajax', 'fallback' => '<b>never</b>'],
        '_summary_atts' => ['rating' => 'this', 'text' => 'never', 'labels' => 'never'],
    ]));
    (function () {
        $this->review->is_approved = true;
        $this->validation->set('failed', false);
    })->call($command);

    expect($command->reloadedReviews())->toContain('id="review-'.$review->ID.'"')
        ->and($command->reloadedSummary())->toContain('glsr-summary')
        ->and($command->reloadedReviews().$command->reloadedSummary())->not->toContain('never');
});

test('an approved review reloads the summary shortcode for the ajax response', function () {
    createReview(['rating' => 5]);
    $command = new CreateReview(new Request(['_summary_atts' => ['rating' => 'this']]));
    (function () {
        $this->review->is_approved = true;
        $this->validation->set('failed', false);
    })->call($command);

    expect($command->reloadedSummary())->toContain('glsr-summary')
        ->toContain('data-reviews="1"');
});

test('the redirect of a form is a web address or nothing', function () {
    $redirect = fn (string $url) => (function () use ($url) {
        add_filter('site-reviews/review/redirect', $filter = fn () => $url);
        try {
            return $this->redirect();
        } finally {
            remove_filter('site-reviews/review/redirect', $filter);
        }
    })->call(new CreateReview(new Request(['content' => 'Fine', 'rating' => '4'])));

    expect($redirect('https://shop.test/thanks/?a=1&b=2'))->toBe('https://shop.test/thanks/?a=1&b=2')
        ->and($redirect('/thanks/'))->toBe('/thanks/')
        ->and($redirect('javascript:alert(1)'))->toBe('')
        ->and($redirect('data:text/html,hello'))->toBe('');
});
