<?php

use GeminiLabs\SiteReviews\Database\CountManager;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Migrations\Migrate_9_0_0;
use GeminiLabs\SiteReviews\Modules\Console;

use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createTerm;
use function GeminiLabs\SiteReviews\Tests\licenseServer;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

uses()->group('plugin');

beforeEach(fn () => resetPluginState());

/*
 * The multisite suite covers the mapped sub-site the migration exists for; on a single
 * site the licence URL did not change.
 */

test('the migration deletes the list of cached api responses', function () {
    update_site_option(glsr()->prefix.'api_transients', ['glsr_api_request_abcdefgh_ijklmnop']);

    (new Migrate_9_0_0())->run();

    expect(get_site_option(glsr()->prefix.'api_transients'))->toBeFalse();
});

test('the migration deletes the per-addon rows 8.3.6 kept for the last licence server answer', function () {
    update_option(glsr()->prefix.'license_answer_site-reviews-images', ['check' => [], 'key' => 'abcdefgh', 'time' => time()]);
    update_option(glsr()->prefix.'license_answer_site-reviews-forms', ['check' => [], 'key' => 'abcdefgh', 'time' => time()]);

    (new Migrate_9_0_0())->run();

    expect(get_option(glsr()->prefix.'license_answer_site-reviews-images'))->toBeFalse()
        ->and(get_option(glsr()->prefix.'license_answer_site-reviews-forms'))->toBeFalse();
});

test('the migration deletes the import file an earlier version left in the temp folder', function () {
    $dir = wp_get_upload_dir()['basedir'].'/site-reviews/temp';
    wp_mkdir_p($dir);
    file_put_contents($dir.'/import.csv', "date,rating\n");
    file_put_contents($dir.'/photo.jpg', 'kept');

    (new Migrate_9_0_0())->run();

    expect(is_file($dir.'/import.csv'))->toBeFalse()
        ->and(is_file($dir.'/photo.jpg'))->toBeTrue();
    unlink($dir.'/photo.jpg');
});

test('on a single site the migration asks the licence server nothing', function () {
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-images', 'a-saved-key');
    $asked = licenseServer([]);

    expect((new Migrate_9_0_0())->run())->toBeTrue()
        ->and($asked)->toHaveCount(0)
        ->and(glsr_get_option('licenses.site-reviews-images'))->toBe('a-saved-key');
});

test('the migration moves a Console saved at level 0 to level 1, and leaves any other level alone', function () {
    update_option(Console::LOG_LEVEL_KEY, '0'); // as the 8.x form saved it
    (new Migrate_9_0_0())->run();
    expect((int) get_option(Console::LOG_LEVEL_KEY))->toBe(Console::INFO);

    update_option(Console::LOG_LEVEL_KEY, Console::WARNING);
    (new Migrate_9_0_0())->run();
    expect((int) get_option(Console::LOG_LEVEL_KEY))->toBe(Console::WARNING);

    delete_option(Console::LOG_LEVEL_KEY);
    (new Migrate_9_0_0())->run();
    expect(get_option(Console::LOG_LEVEL_KEY))->toBeFalse();
});

/*
 * The assigned categories. Before 9.0 the plugin saved the term taxonomy id WordPress hands to
 * set_object_terms as a term id. Where the two differ a review was saved under another term or
 * its row was dropped, so the migration uses the categories in WordPress.
 */

test('the migration makes the assigned categories match the categories in wordpress', function () {
    global $wpdb;
    $category = createTerm(['taxonomy' => glsr()->taxonomy]);
    $removed = createTerm(['taxonomy' => glsr()->taxonomy]);
    $tag = createTerm();
    $review = createReview(['assigned_terms' => [$category, $removed]]);
    $table = glsr(Tables::class)->table('assigned_terms');
    // save the category under another term
    $wpdb->update($table, ['term_id' => $tag], ['rating_id' => $review->rating_id, 'term_id' => $category]);
    // remove a category in wordpress only
    $wpdb->delete($wpdb->term_relationships, [
        'object_id' => $review->ID,
        'term_taxonomy_id' => get_term($removed)->term_taxonomy_id,
    ]);
    glsr(CountManager::class)->terms($tag);
    wp_cache_flush();

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([$removed, $tag])
        ->and(get_term_meta($tag, CountManager::META_REVIEWS, true))->toBe('1');

    (new Migrate_9_0_0())->run();

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe([$category])
        ->and(get_term_meta($category, CountManager::META_REVIEWS, true))->toBe('1')
        ->and(get_term_meta($tag, CountManager::META_REVIEWS, true))->toBe('');
});

test('the migration leaves the assigned categories alone when they match wordpress', function () {
    $review = createReview(['assigned_terms' => createTerm(['taxonomy' => glsr()->taxonomy])]);
    $assigned = $review->assigned_terms;
    $recalculated = 0;
    add_action('site-reviews/ratings/count/all', function () use (&$recalculated) {
        ++$recalculated;
    });

    (new Migrate_9_0_0())->run();

    expect(glsr_get_review($review->ID)->assigned_terms)->toBe($assigned)
        ->and($recalculated)->toBe(0);
});
