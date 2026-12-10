<?php

use GeminiLabs\SiteReviews\Commands\Geolocation\GeolocateReview;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Response;
use GeminiLabs\SiteReviews\Tests\NullQueue;

use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\interceptHttp;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * Geolocating a SINGLE review — the per-review lookup from the queued action, not the bulk
 * GeolocateReviews tool. The happy path (a successful lookup stored beside the review) is covered by
 * the batch command's tests; pinned here is the failure path.
 *
 * A lookup that does not come back is neither dropped nor looped forever: it is retried on a
 * transient counter and given up after MAX_RETRIES consecutive failures. Wrong, and a dead licence
 * server (or an unplaceable IP) either reschedules endlessly or abandons on the first hiccup.
 */

beforeEach(fn () => resetPluginState());

function geolocateOneReview(int $reviewId): GeolocateReview
{
    return new GeolocateReview(new Request(['review_id' => $reviewId]));
}

function geolocateOneRetryKey(int $reviewId): string
{
    return glsr()->prefix."geolocation_retry_{$reviewId}";
}

test('a lookup that fails is retried, and the failure is counted', function () {
    // handle() sees the lookup fail and reschedules; the transient counter is what stops that
    // rescheduling from running for ever.
    $review = createReview(['ip_address' => '203.0.113.9']); // a real, non-local address
    interceptHttp(['response' => ['code' => 500, 'message' => 'Server Error']]); // the far end says no

    geolocateOneReview($review->ID)->handle();

    expect((int) get_transient(geolocateOneRetryKey($review->ID)))->toBe(1); // one failed attempt recorded
    // and the retry was queued for THIS review (NullQueue records the call)
    $retries = NullQueue::calls('once', GeolocateReview::QUEUED_ACTION_KEY);
    expect($retries)->toHaveCount(1)
        ->and($retries[0]['args'])->toBe(['review_id' => $review->ID]);
});

test('a lookup is abandoned once the retry limit is reached', function () {
    // At the limit the counter is cleared and the review is given up on, rather than the count
    // climbing past the limit and the lookup being rescheduled anyway.
    $review = createReview(['ip_address' => '203.0.113.9']);
    set_transient(geolocateOneRetryKey($review->ID), GeolocateReview::MAX_RETRIES); // already at the limit
    $failed = new Response(new \WP_Error('http_request_failed', 'cURL error 28'));

    protectedMethod(GeolocateReview::class, 'retryLookup')
        ->invoke(geolocateOneReview($review->ID), $failed);

    expect(get_transient(geolocateOneRetryKey($review->ID)))->toBeFalse(); // cleared, not incremented
    expect(NullQueue::calls('once', GeolocateReview::QUEUED_ACTION_KEY))->toBe([]); // and NOT rescheduled
});

test('the response carries the location and any notices', function () {
    $command = geolocateOneReview(createReview()->ID);

    $response = $command->response();

    expect($response)->toHaveKey('location')
        ->and($response)->toHaveKey('notices')
        ->and($response['location'])->toBe([]); // nothing geolocated on a fresh command
});

test('a new review is queued for geolocation only when it can be placed', function () {
    // GeolocationController::geolocateReview — the review/created listener that queues the
    // lookup. It stands down for imports, for sites with the setting off, and for local IPs.
    $controller = glsr(GeminiLabs\SiteReviews\Controllers\GeolocationController::class);
    $queued = fn () => NullQueue::calls('once', 'queue/geolocation');

    $local = createReview(); // its ip is 127.0.0.1
    NullQueue::$calls = [];
    glsr(GeminiLabs\SiteReviews\Database\OptionManager::class)->set('settings.reviews.geolocation', 'yes');
    $controller->geolocateReview($local);
    expect($queued())->toBe([]); // local ip: nothing to look up

    $placeable = glsr_create_review([
        'content' => 'A review from somewhere placeable on the map.',
        'ip_address' => '203.0.113.9',
        'rating' => 5,
        'title' => 'Placeable',
    ]);
    NullQueue::$calls = [];
    $controller->geolocateReview($placeable);
    expect($queued())->toHaveCount(1)
        ->and($queued()[0]['args'])->toBe(['review_id' => $placeable->ID]);

    glsr(GeminiLabs\SiteReviews\Database\OptionManager::class)->set('settings.reviews.geolocation', 'no');
    NullQueue::$calls = [];
    $controller->geolocateReview($placeable);
    expect($queued())->toBe([]); // the setting is off
});
