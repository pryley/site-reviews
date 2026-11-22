<?php

use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Database\ReviewManager;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

uses()->group('plugin');

beforeEach(fn () => resetPluginState());

/*
 * WordPress strips one layer of backslashes from a meta value on every write, so PostMeta::set()
 * slashes the value it is given and a caller passes the value as it is.
 */

test('a meta value is read back as it was set, backslashes included, as a string and inside a list', function () {
    global $wpdb;
    $postId = createPost();
    $values = [
        'a backslash' => 'C:\\Users\\me',
        'a doubled backslash' => 'a\\\\b',
        'an escaped quote' => "it\\'s",
        'a list' => ['path' => 'C:\\Users', 'nested' => ['x\\y', 'plain']],
        'a number' => 12.5,
        'a slash at the end' => 'ends with \\',
    ];
    foreach ($values as $key => $value) {
        expect(glsr(PostMeta::class)->set($postId, $key, $value))->toBeTrue($key)
            ->and(glsr(PostMeta::class)->get($postId, $key))->toBe(is_float($value) ? (string) $value : $value, $key);
        $stored = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $postId, $key));
        expect($stored)->toBe((string) maybe_serialize($value), "{$key} is stored as WordPress serializes it");
    }
});

test('a Prefixed method puts an underscore before the key and the others use the key as given', function () {
    $postId = createPost();
    glsr(PostMeta::class)->setPrefixed($postId, 'colour', 'C:\\red');

    expect(get_post_meta($postId, '_colour', true))->toBe('C:\\red')
        ->and(glsr(PostMeta::class)->getPrefixed($postId, 'colour'))->toBe('C:\\red')
        ->and(glsr(PostMeta::class)->get($postId, '_colour'))->toBe('C:\\red')
        ->and(glsr(PostMeta::class)->exists($postId, 'colour'))->toBeFalse()
        ->and(glsr(PostMeta::class)->existsPrefixed($postId, 'colour'))->toBeTrue();

    glsr(PostMeta::class)->deletePrefixed($postId, 'colour');

    expect(metadata_exists('post', $postId, '_colour'))->toBeFalse()
        ->and(glsr(PostMeta::class)->addPrefixed($postId, 'event', 'C:\\one'))->toBeTrue()
        ->and(get_post_meta($postId, '_event', false))->toBe(['C:\\one']);
});

test('add() puts a row next to the others, backslashes included, and a unique add refuses a second row', function () {
    $postId = createPost();

    expect(glsr(PostMeta::class)->add($postId, '_event', 'C:\\one'))->toBeTrue()
        ->and(glsr(PostMeta::class)->add($postId, '_event', 'C:\\two'))->toBeTrue()
        ->and(get_post_meta($postId, '_event', false))->toBe(['C:\\one', 'C:\\two'])
        ->and(glsr(PostMeta::class)->add($postId, '_seeded', 'a', true))->toBeTrue()
        ->and(glsr(PostMeta::class)->add($postId, '_seeded', 'b', true))->toBeFalse()
        ->and(get_post_meta($postId, '_seeded', false))->toBe(['a']);
});

test('a custom value, a response and a revision snapshot keep their backslashes through the review writers', function () {
    $review = createReview();
    glsr(ReviewManager::class)->updateCustom($review->ID, ['path' => 'C:\\Users\\me']);
    glsr(ReviewManager::class)->updateResponse($review->ID, ['response' => 'See C:\\Users\\me and a\\\\b']);
    $review = glsr_get_review($review->ID);

    expect($review->custom()->path)->toBe('C:\\Users\\me')
        ->and($review->response)->toBe('See C:\\Users\\me and a\\\\b');

    $revisionId = (int) wp_save_post_revision($review->ID);
    $snapshot = glsr(PostMeta::class)->get($revisionId, '_review');

    expect($revisionId)->toBeGreaterThan(0)
        ->and($snapshot)->toBeArray()
        ->and($snapshot['response'] ?? null)->toBe('See C:\\Users\\me and a\\\\b');
});
