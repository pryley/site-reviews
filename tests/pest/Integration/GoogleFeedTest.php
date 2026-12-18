<?php

use GeminiLabs\SiteReviews\Commands\WriteGoogleFeed;
use GeminiLabs\SiteReviews\Controllers\QueueController;
use GeminiLabs\SiteReviews\Modules\GoogleFeed;
use GeminiLabs\SiteReviews\Modules\GoogleFeed\Xml;
use GeminiLabs\SiteReviews\Tests\NullQueue;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The Google product reviews feed.
 *
 * Google Merchant Center fetches one XML file and treats it as the full set: a review missing from
 * the next file is deleted at Google. So the tests weigh what is in the file, what is left out, and
 * that a half-written file never replaces a complete one. The post type stands in for a store's
 * product; an integration enables its own.
 */

beforeEach(function () {
    resetPluginState();
    glsr(GoogleFeed::class)->remove();
    add_filter('site-reviews/google-feed/post_types', fn () => ['page', 'post']); // the stores that are running
});

afterEach(function () {
    glsr(GoogleFeed::class)->remove();
});

function feedXml(): \SimpleXMLElement
{
    return new \SimpleXMLElement((string) file_get_contents(glsr(GoogleFeed::class)->path()));
}

/**
 * A writer of two reviews at a time.
 */
function smallBatches(): \Closure
{
    return fn (int $afterId, int $run) => new class($afterId, $run) extends WriteGoogleFeed {
        public const PER_BATCH = 2;
    };
}

function writeFeed(): void
{
    glsr(QueueController::class)->writeGoogleFeed();
}

test('enabling a post type schedules the daily write', function () {
    glsr(GoogleFeed::class)->enable('post');

    $calls = NullQueue::calls('recurring', GoogleFeed::QUEUED_ACTION);

    expect(glsr(GoogleFeed::class)->postTypes())->toBe(['post'])
        ->and($calls)->toHaveCount(1)
        ->and($calls[0]['args'])->toBe([])
        ->and($calls[0]['timestamp'])->toBeGreaterThan(time() + 30);
});

test('enabling a second post type writes the file again without waiting a day', function () {
    glsr(GoogleFeed::class)->enable('post');
    NullQueue::$calls = [];

    glsr(GoogleFeed::class)->enable('page');

    expect(NullQueue::calls('cancelAll', GoogleFeed::QUEUED_ACTION))->toHaveCount(1)
        ->and(NullQueue::calls('recurring', GoogleFeed::QUEUED_ACTION))->toHaveCount(1);

    NullQueue::$calls = [];
    glsr(GoogleFeed::class)->enable('page');

    expect(NullQueue::calls('cancelAll', GoogleFeed::QUEUED_ACTION))->toBe([]);
});

test('a lost schedule is restored only while the feed is on', function () {
    do_action('action_scheduler_ensure_recurring_actions');
    expect(NullQueue::calls('recurring', GoogleFeed::QUEUED_ACTION))->toBe([]);

    glsr(GoogleFeed::class)->update(['post_types' => ['post']]);
    do_action('action_scheduler_ensure_recurring_actions');

    expect(NullQueue::calls('recurring', GoogleFeed::QUEUED_ACTION))->toHaveCount(1);
});

test('the last file is kept while a store is not running', function () {
    createReview(['assigned_posts' => createPost()]);
    glsr(GoogleFeed::class)->enable('post');
    writeFeed();
    $before = file_get_contents(glsr(GoogleFeed::class)->path());
    remove_all_filters('site-reviews/google-feed/post_types');
    createReview(['assigned_posts' => createPost()]);

    writeFeed();

    expect(file_get_contents(glsr(GoogleFeed::class)->path()))->toBe($before)
        ->and(glsr(GoogleFeed::class)->isEnabled())->toBeTrue()
        ->and(glsr(GoogleFeed::class)->status())->toContain('with 1 review.<br>Updates are paused');
});

test('disabling the last post type deletes the file and its schedule', function () {
    createReview(['assigned_posts' => createPost()]);
    glsr(GoogleFeed::class)->enable('post');
    writeFeed();
    expect(glsr(GoogleFeed::class)->path())->toBeFile();

    glsr(GoogleFeed::class)->disable('post');

    expect(file_exists(glsr(GoogleFeed::class)->path()))->toBeFalse()
        ->and(glsr(GoogleFeed::class)->isEnabled())->toBeFalse()
        ->and(NullQueue::calls('cancelAll', GoogleFeed::QUEUED_ACTION))->not->toBeEmpty();
});

test('disabling one of two post types keeps the feed', function () {
    glsr(GoogleFeed::class)->enable('post');
    glsr(GoogleFeed::class)->enable('page');

    glsr(GoogleFeed::class)->disable('post');

    expect(glsr(GoogleFeed::class)->postTypes())->toBe(['page']);
});

test('a write that finds the feed disabled removes the file', function () {
    createReview(['assigned_posts' => createPost()]);
    glsr(GoogleFeed::class)->enable('post');
    writeFeed();
    delete_option(glsr()->prefix.'google_feed');

    writeFeed();

    expect(file_exists(glsr(GoogleFeed::class)->path()))->toBeFalse();
});

test('the file holds an approved review of an enabled post type', function () {
    $postId = createPost(['post_title' => 'Blue Mug']);
    $review = createReview([
        'assigned_posts' => $postId,
        'content' => "Keeps tea warm & looks \"great\" <3\nSecond line.",
        'date' => '2026-03-04 05:06:07',
        'name' => 'Jane & Bo Smith',
        'rating' => 4,
        'title' => 'Good & sturdy',
    ]);
    glsr(GoogleFeed::class)->enable('post');

    writeFeed();

    $xml = feedXml();
    $entry = $xml->reviews->review[0];
    expect((string) $xml->version)->toBe(Xml::VERSION)
        ->and((string) $xml->publisher->name)->not->toBe('')
        ->and($xml->reviews->review)->toHaveCount(1)
        ->and((string) $entry->review_id)->toBe((string) $review->ID)
        ->and((string) $entry->reviewer->name)->toBe('Jane & Bo Smith')
        ->and((string) $entry->review_timestamp)->toBe(mysql2date('Y-m-d\TH:i:s\Z', $review->date_gmt, false))
        ->and((string) $entry->title)->toBe('Good & sturdy')
        ->and((string) $entry->content)->toBe("Keeps tea warm & looks \"great\" <3\n\nSecond line.")
        ->and((string) $entry->review_url)->toBe(get_permalink($postId))
        ->and((string) $entry->review_url['type'])->toBe('group')
        ->and((string) $entry->ratings->overall)->toBe('4')
        ->and((string) $entry->ratings->overall['min'])->toBe('1')
        ->and((string) $entry->ratings->overall['max'])->toBe('5')
        ->and((string) $entry->products->product->product_name)->toBe('Blue Mug')
        ->and((string) $entry->products->product->product_url)->toBe(get_permalink($postId))
        ->and(isset($entry->is_verified_purchase))->toBeFalse();
});

test('the file leaves out what Google does not take', function () {
    $postId = createPost();
    $kept = createReview(['assigned_posts' => $postId]);
    createReview(['assigned_posts' => $postId, 'is_approved' => false]);
    createReview(['assigned_posts' => $postId, 'content' => '']);
    $google = createReview(['assigned_posts' => $postId]);
    glsr(\GeminiLabs\SiteReviews\Database::class)->update('ratings', ['type' => 'google'], ['review_id' => $google->ID]);
    createReview(['assigned_posts' => createPost(['post_type' => 'page'])]);
    createReview(['assigned_posts' => createPost(['post_status' => 'draft'])]);
    createReview();
    glsr(GoogleFeed::class)->enable('post');

    writeFeed();

    $ids = array_map('strval', feedXml()->xpath('//review_id'));
    expect($ids)->toBe([(string) $kept->ID])
        ->and(glsr(GoogleFeed::class)->state()['count'])->toBe(1);
});

test('the file holds no email, IP address or user ID', function () {
    createReview([
        'assigned_posts' => createPost(),
        'email' => 'jane.private@example.org',
        'ip_address' => '203.0.113.77',
    ]);
    glsr(GoogleFeed::class)->enable('post');

    writeFeed();

    $contents = (string) file_get_contents(glsr(GoogleFeed::class)->path());
    expect($contents)->not->toContain('jane.private@example.org');
    expect($contents)->not->toContain('203.0.113.77');
    expect($contents)->not->toContain('reviewer_id');
});

test('the reviewer name follows the Name Format setting', function () {
    glsr(\GeminiLabs\SiteReviews\Database\OptionManager::class)->set('settings.reviews.name.format', 'first');
    createReview(['assigned_posts' => createPost(), 'name' => 'Jane Smith']);
    glsr(GoogleFeed::class)->enable('post');

    writeFeed();

    expect((string) feedXml()->reviews->review->reviewer->name)->toBe('Jane');
});

test('a review of two products is one entry that lists both', function () {
    $first = createPost();
    $second = createPost();
    createReview(['assigned_posts' => [$first, $second]]);
    glsr(GoogleFeed::class)->enable('post');

    writeFeed();

    $xml = feedXml();
    $urls = array_map('strval', $xml->xpath('//product_url'));
    sort($urls);
    $expected = [get_permalink($first), get_permalink($second)];
    sort($expected);
    expect($xml->reviews->review)->toHaveCount(1)
        ->and($urls)->toBe($expected);
});

test('a filter adds product numbers and a hostile value cannot break the file', function () {
    createReview(['assigned_posts' => createPost()]);
    glsr(GoogleFeed::class)->enable('post');
    add_filter('site-reviews/google-feed/product', function (array $product) {
        $product['brands'] = ['Acme & "Sons"'];
        $product['gtins'] = ['00012345600012', 'not-a-gtin', '123'];
        $product['skus'] = ['MUG-1', 'MUG-1', ''];
        $product['unknown'] = '</product>';
        return $product;
    });
    add_filter('site-reviews/google-feed/review', function (array $entry) {
        $entry['is_verified_purchase'] = true;
        $entry['reviewer_images'] = ['https://example.org/a.jpg?x=1&y=2', 'javascript:alert(1)'];
        $entry['unknown'] = '</review>';
        return $entry;
    });

    writeFeed();

    $entry = feedXml()->reviews->review[0];
    $ids = $entry->products->product->product_ids;
    expect(array_map('strval', $ids->xpath('gtins/gtin')))->toBe(['00012345600012'])
        ->and(array_map('strval', $ids->xpath('skus/sku')))->toBe(['MUG-1'])
        ->and((string) $ids->brands->brand)->toBe('Acme & "Sons"')
        ->and((string) $entry->is_verified_purchase)->toBe('true')
        ->and(array_map('strval', $entry->xpath('reviewer_images/reviewer_image/url')))->toBe(['https://example.org/a.jpg?x=1&y=2'])
        ->and(array_map(fn ($node) => $node->getName(), $entry->xpath('*')))->toBe([ // the order Google's XSD requires
            'review_id', 'reviewer', 'review_timestamp', 'title', 'content', 'review_url',
            'reviewer_images', 'ratings', 'products', 'is_verified_purchase',
        ])
        ->and(array_map(fn ($node) => $node->getName(), $ids->xpath('*')))->toBe(['gtins', 'skus', 'brands'])
        ->and(array_map(fn ($node) => $node->getName(), $entry->products->product->xpath('*')))->toBe(['product_ids', 'product_name', 'product_url'])
        ->and((string) file_get_contents(glsr(GoogleFeed::class)->path()))->not->toContain('unknown');
});

test('a filter that empties a required value leaves the review out', function () {
    createReview(['assigned_posts' => createPost()]);
    glsr(GoogleFeed::class)->enable('post');
    add_filter('site-reviews/google-feed/review', fn (array $entry) => array_merge($entry, ['content' => '']));

    writeFeed();

    expect(feedXml()->xpath('//review'))->toBe([])
        ->and(glsr(GoogleFeed::class)->state()['count'])->toBe(0);
});

test('a review with an empty name is anonymous', function () {
    $review = createReview(['assigned_posts' => createPost()]);
    glsr(\GeminiLabs\SiteReviews\Database::class)->update('ratings', ['name' => ''], ['review_id' => $review->ID]);
    glsr(GoogleFeed::class)->enable('post');

    writeFeed();

    $name = feedXml()->reviews->review->reviewer->name;
    expect((string) $name)->toBe('Anonymous')
        ->and((string) $name['is_anonymous'])->toBe('true');
});

test('a large feed is written a batch at a time and replaces the file only when complete', function () {
    $postId = createPost();
    $ids = [];
    foreach (range(1, 5) as $i) {
        $ids[] = createReview(['assigned_posts' => $postId])->ID;
    }
    glsr(GoogleFeed::class)->enable('post');
    wp_mkdir_p(dirname(glsr(GoogleFeed::class)->path()));
    file_put_contents(glsr(GoogleFeed::class)->path(), 'the previous file');
    $command = smallBatches();

    $command(0, 0)->handle();
    $run = glsr(GoogleFeed::class)->state()['run'];
    $next = NullQueue::calls('once', GoogleFeed::QUEUED_ACTION);

    expect($next)->toHaveCount(1)
        ->and($next[0]['args'])->toBe(['after_id' => $ids[1], 'run' => $run])
        ->and(file_get_contents(glsr(GoogleFeed::class)->path()))->toBe('the previous file');

    $command($ids[1], $run)->handle();
    $command($ids[3], $run)->handle();

    expect(array_map('intval', array_map('strval', feedXml()->xpath('//review_id'))))->toBe($ids)
        ->and(glsr(GoogleFeed::class)->state()['count'])->toBe(5)
        ->and(glsr(GoogleFeed::class)->state()['written'])->toBeGreaterThan(0)
        ->and(file_exists(glsr(GoogleFeed::class)->tempPath()))->toBeFalse();
});

test('a review approved or unapproved between batches does not repeat or drop another', function () {
    $postId = createPost();
    $ids = [];
    foreach (range(1, 5) as $i) {
        $ids[] = createReview(['assigned_posts' => $postId, 'is_approved' => 1 !== $i])->ID;
    }
    glsr(GoogleFeed::class)->enable('post');
    $command = smallBatches();

    $command(0, 0)->handle(); // the second and third review
    wp_update_post(['ID' => $ids[0], 'post_status' => 'publish']);
    $command($ids[2], glsr(GoogleFeed::class)->state()['run'])->handle();
    $command($ids[4], glsr(GoogleFeed::class)->state()['run'])->handle();

    expect(array_map('intval', array_map('strval', feedXml()->xpath('//review_id'))))->toBe(array_slice($ids, 1));

    $command(0, 0)->handle(); // the first and second review
    wp_update_post(['ID' => $ids[0], 'post_status' => 'pending']);
    $command($ids[1], glsr(GoogleFeed::class)->state()['run'])->handle();
    $command($ids[3], glsr(GoogleFeed::class)->state()['run'])->handle();

    expect(array_map('intval', array_map('strval', feedXml()->xpath('//review_id'))))->toBe($ids);
});

test('a batch that finds the temporary file gone keeps the last file', function () {
    $postId = createPost();
    $ids = [];
    foreach (range(1, 3) as $i) {
        $ids[] = createReview(['assigned_posts' => $postId])->ID;
    }
    glsr(GoogleFeed::class)->enable('post');
    writeFeed();
    $before = file_get_contents(glsr(GoogleFeed::class)->path());
    $command = smallBatches();
    $command(0, 0)->handle();
    unlink(glsr(GoogleFeed::class)->tempPath());

    $command($ids[1], glsr(GoogleFeed::class)->state()['run'])->handle();

    expect(file_get_contents(glsr(GoogleFeed::class)->path()))->toBe($before)
        ->and(file_exists(glsr(GoogleFeed::class)->tempPath()))->toBeFalse();
});

test('a batch from a run that was replaced writes nothing', function () {
    $postId = createPost();
    createReview(['assigned_posts' => $postId]);
    glsr(GoogleFeed::class)->enable('post');
    writeFeed();
    $before = file_get_contents(glsr(GoogleFeed::class)->path());

    (new WriteGoogleFeed(2, 123))->handle();

    expect(file_get_contents(glsr(GoogleFeed::class)->path()))->toBe($before)
        ->and(file_exists(glsr(GoogleFeed::class)->tempPath()))->toBeFalse();
});

test('the status gives the address, the instruction and when the file was written on three lines', function () {
    createReview(['assigned_posts' => createPost()]);
    glsr(GoogleFeed::class)->enable('post');

    expect(glsr(GoogleFeed::class)->status())->toContain('The file is being written.');

    writeFeed();
    $lines = explode('<br>', glsr(GoogleFeed::class)->status());

    expect($lines)->toHaveCount(3)
        ->and($lines[0])->toBe(sprintf('<code>%s</code>', esc_url(glsr(GoogleFeed::class)->url())))
        ->and($lines[1])->toBe('Add this address to Google Merchant Center as a product reviews source.')
        ->and($lines[2])->toStartWith('Written ')
        ->and($lines[2])->toEndWith('with 1 review.');

    glsr(GoogleFeed::class)->update(['count' => 50]);

    expect(glsr(GoogleFeed::class)->status())->toContain('with 50 reviews.');
});

test('the status says when the file could not be written', function () {
    glsr(GoogleFeed::class)->enable('post');
    glsr(GoogleFeed::class)->update(['has_error' => true]);

    expect(glsr(GoogleFeed::class)->status())->toContain('could not be written');
});
