<?php

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\Controller as WooCommerceController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\ExperimentsController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\OrderReviewsController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Commands\MigrateProductRatings;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers\ProductController;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\ProductCommentQuery;
use GeminiLabs\SiteReviews\Modules\Console;
use GeminiLabs\SiteReviews\Request;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\sqlStatements;
use function GeminiLabs\SiteReviews\Tests\withSqliteTables;

/*
 * The WooCommerce integration's answers to the two review pipelines that
 * bypass the plugin.
 *
 * The Product Reviews block: its new inner-blocks structure renders
 * WooCommerce's own comment-based reviews UI, so the integration blanks it and
 * lets the Product Details block's hide-empty pass drop the accordion item —
 * the plugin's reviews arrive through that block's compatibility layer. The
 * legacy structure (no inner blocks) routes through comments_template(), which
 * the integration already owns, and must pass through untouched.
 *
 * The Customer Review Request feature (WooCommerce 10.8+): reviews arrive as
 * comments from WooCommerce's own Review Order page. Each one is converted to
 * a plugin review and the comment is marked as imported, exactly as the batch
 * importer would mark it. Comments are real WordPress here; only the half that
 * would need a WooCommerce return value stays untested (the stubs return
 * nothing).
 */

beforeEach(function () {
    resetPluginState();
});

function convertedComment(array $overrides = []): int
{
    $productId = createPost(['post_type' => 'product']);
    $commentId = wp_insert_comment(wp_slash(array_merge([
        'comment_approved' => '1',
        'comment_author' => 'Jane Doe',
        'comment_author_email' => 'jane@example.org',
        'comment_content' => 'Sturdy, arrived early.',
        'comment_post_ID' => $productId,
        'comment_type' => 'review',
    ], $overrides)));
    add_comment_meta($commentId, 'rating', 4, true);

    return $commentId;
}

test('the legacy product reviews block passes through untouched', function () {
    $html = '<div class="wp-block-woocommerce-product-reviews">legacy</div>';

    expect(glsr(ProductController::class)->filterProductReviewsBlock($html, ['innerBlocks' => []]))
        ->toBe($html);
});

test('the inner-blocks product reviews block is blanked', function () {
    $parsed = ['innerBlocks' => [['blockName' => 'woocommerce/product-reviews-title']]];

    expect(glsr(ProductController::class)->filterProductReviewsBlock('<div>native</div>', $parsed))
        ->toBe('');
});

test('the inner-blocks product reviews block survives when the compatibility layer is off', function () {
    add_filter('woocommerce_disable_compatibility_layer', '__return_true');
    $parsed = ['innerBlocks' => [['blockName' => 'woocommerce/product-reviews-title']]];

    expect(glsr(ProductController::class)->filterProductReviewsBlock('<div>native</div>', $parsed))
        ->toBe('<div>native</div>');

    remove_filter('woocommerce_disable_compatibility_layer', '__return_true');
});

test('a submitted review-order comment becomes a review and is marked imported', function () {
    $commentId = convertedComment();
    $comment = get_comment($commentId);

    glsr(OrderReviewsController::class)->convertSubmittedReviews(new \WC_Order(), [
        ['comment_id' => $commentId, 'status' => 'ok'],
    ]);

    $reviews = glsr_get_reviews(['assigned_posts' => $comment->comment_post_ID]);
    expect($reviews->total)->toBe(1);
    expect($reviews->reviews[0]->content)->toBe('Sturdy, arrived early.')
        ->and($reviews->reviews[0]->rating)->toBe(4)
        ->and($reviews->reviews[0]->email)->toBe('jane@example.org');
    expect(get_comment_meta($commentId, 'imported', true))->toBe('1');
});

test('a converted review-order comment keeps its date', function () {
    $commentId = convertedComment();
    wp_update_comment([
        'comment_ID' => $commentId,
        'comment_date' => '2024-02-03 04:05:06',
        'comment_date_gmt' => '2024-02-03 04:05:06',
    ]);
    $comment = get_comment($commentId);

    glsr(OrderReviewsController::class)->convertSubmittedReviews(new \WC_Order(), [
        ['comment_id' => $commentId, 'status' => 'ok'],
    ]);

    $reviews = glsr_get_reviews(['assigned_posts' => $comment->comment_post_ID]);
    expect(get_post_field('post_date', $reviews->reviews[0]->ID))->toBe('2024-02-03 04:05:06')
        ->and(get_post_field('post_date_gmt', $reviews->reviews[0]->ID))->toBe('2024-02-03 04:05:06');
});

test('an edited review-order comment is not converted twice', function () {
    $commentId = convertedComment();
    $comment = get_comment($commentId);
    $results = [['comment_id' => $commentId, 'status' => 'ok']];

    glsr(OrderReviewsController::class)->convertSubmittedReviews(new \WC_Order(), $results);
    glsr(OrderReviewsController::class)->convertSubmittedReviews(new \WC_Order(), $results);

    expect(glsr_get_reviews(['assigned_posts' => $comment->comment_post_ID])->total)->toBe(1);
});

test('eligible items pass through when nothing matches a review', function () {
    $items = ['not-an-order-item'];

    expect(glsr(OrderReviewsController::class)->filterEligibleItems($items, new \WC_Order()))
        ->toBe($items);
});

/*
 * The gatekeeper on the settings save. WooCommerce is not installed in this
 * environment, which is a BLOCKING-grade error — the strongest possible
 * grounds for refusal — so what these two tests pin is the invariant: a fresh
 * enable attempt is refused, but an integration that is already enabled is
 * NEVER disabled by saving settings, whatever the gatekeeper thinks.
 */

test('enabling the integration without woocommerce is refused', function () {
    glsr(OptionManager::class)->set('settings.integrations.woocommerce.enabled', 'no');
    $settings = ['settings' => ['integrations' => ['woocommerce' => ['enabled' => 'yes']]]];

    $result = glsr(WooCommerceController::class)->filterSettingsCallback($settings, $settings);

    expect($result['settings']['integrations']['woocommerce']['enabled'])->toBe('no');
});

test('a save of another tab keeps the three templates, a save with markup stores what a post keeps, and a stored wrapper reads back', function () {
    $templates = [
        'form' => '<div class="wrap"><h3>Write one</h3>[site_reviews_form assigned_posts="post_id"]</div>',
        'reviews' => '<section>[site_reviews assigned_posts="post_id" display="5"]</section>',
        'summary' => '[site_reviews_summary assigned_posts="post_id"]',
    ];
    foreach ($templates as $key => $template) {
        glsr(OptionManager::class)->set("settings.integrations.woocommerce.{$key}", $template);
    }
    $saved = glsr(\GeminiLabs\SiteReviews\Controllers\SettingsController::class)->sanitizeSettingsCallback(['settings' => ['general' => ['require' => ['approval' => 'yes']]]]); // the General tab
    foreach ($templates as $key => $template) {
        expect(Arr::get($saved, "settings.integrations.woocommerce.{$key}"))->toBe($template, $key)
            ->and(glsr_get_option("integrations.woocommerce.{$key}"))->toBe($template, $key); // the stored wrapper reads back
    }
    $saved = glsr(\GeminiLabs\SiteReviews\Controllers\SettingsController::class)->sanitizeSettingsCallback(['settings' => ['integrations' => ['woocommerce' => [
        'reviews' => '<div class="wrap" onclick="x"><script>y</script>[site_reviews display="3"]</div>',
    ]]]]);
    expect(Arr::get($saved, 'settings.integrations.woocommerce.reviews'))->toBe('<div class="wrap">[site_reviews assigned_posts="post_id" display="3"]</div>'); // what a post keeps, with the assignment added
});

test('saving settings never disables an enabled integration', function () {
    glsr(OptionManager::class)->set('settings.integrations.woocommerce.enabled', 'yes');
    $settings = ['settings' => ['integrations' => ['woocommerce' => ['enabled' => 'yes']]]];

    $result = glsr(WooCommerceController::class)->filterSettingsCallback($settings, $settings);

    expect($result['settings']['integrations']['woocommerce']['enabled'])->toBe('yes');
});

/*
 * The wp_comments experiment: answer faithfully, or leave the query to
 * WordPress. The comment queries below never run against the database — the
 * controller is called directly, as the comments_pre_query filter would call
 * it — so what is asserted is the translation itself.
 */

function wooCommentQuery(array $vars): \WP_Comment_Query
{
    $query = new \WP_Comment_Query();
    $query->query_vars = $vars;
    return $query;
}

function wooProductReview(int $productId, array $overrides = []): \GeminiLabs\SiteReviews\Review
{
    return glsr_create_review(array_merge([
        'assigned_posts' => $productId,
        'content' => 'Sturdy, arrived early.',
        'email' => 'jane@example.org',
        'is_approved' => true,
        'name' => 'Jane Doe',
        'rating' => 5,
    ], $overrides));
}

test('a comment query with no faithful translation is left to wordpress, and its vars are logged', function () {
    glsr(OptionManager::class)->set('settings.advanced.debug', 'yes');
    glsr(Console::class)->clear();
    $query = wooCommentQuery([
        'meta_query' => [['key' => '_review_order_id', 'value' => 123]],
        'type' => 'review',
    ]);

    expect(glsr(ExperimentsController::class)->filterProductCommentsQuery(null, $query))->toBeNull()
        ->and(glsr(Console::class)->getRaw())->toContain('[key] => _review_order_id');

    glsr(OptionManager::class)->set('settings.advanced.debug', 'no');
});

test('a translated comment query is cached by its review args and the kind of result', function () {
    $translator = glsr(ProductCommentQuery::class);
    $vars = ['post_id' => 12, 'type' => 'review'];

    $comments = $translator->hash(glsr()->args($vars));

    expect($translator->hash(glsr()->args($vars)))->toBe($comments)
        ->and($translator->hash(glsr()->args($vars + ['count' => true])))->not->toBe($comments)
        ->and($translator->hash(glsr()->args($vars + ['fields' => 'ids'])))->not->toBe($comments)
        ->and($translator->hash(glsr()->args(['post_id' => 13, 'type' => 'review'])))->not->toBe($comments);
});

test('a comment query scoped by author email answers with matching reviews', function () {
    $productId = createPost(['post_type' => 'product']);
    wooProductReview($productId);
    wooProductReview($productId, ['email' => 'sam@example.org', 'name' => 'Sam Doe', 'rating' => 3]);

    $comments = glsr(ExperimentsController::class)->filterProductCommentsQuery(null, wooCommentQuery([
        'author_email' => 'sam@example.org',
        'post_id' => $productId,
        'type' => 'review',
    ]));

    expect($comments)->toHaveCount(1);
    expect($comments[0]->comment_author_email)->toBe('sam@example.org');
});

test('a count comment query answers with an integer', function () {
    $productId = createPost(['post_type' => 'product']);
    wooProductReview($productId);
    wooProductReview($productId, ['email' => 'sam@example.org', 'name' => 'Sam Doe']);

    $count = glsr(ExperimentsController::class)->filterProductCommentsQuery(null, wooCommentQuery([
        'count' => true,
        'post_id' => $productId,
        'type' => 'review',
    ]));

    expect($count)->toBe(2);
});

test('an ids comment query answers with review ids', function () {
    $productId = createPost(['post_type' => 'product']);
    $review = wooProductReview($productId);

    $ids = glsr(ExperimentsController::class)->filterProductCommentsQuery(null, wooCommentQuery([
        'fields' => 'ids',
        'post_id' => $productId,
        'type' => 'review',
    ]));

    expect($ids)->toBe([$review->ID]);
});

test('a hold status comment query answers with unapproved reviews only', function () {
    $productId = createPost(['post_type' => 'product']);
    wooProductReview($productId);
    wooProductReview($productId, ['email' => 'sam@example.org', 'is_approved' => false, 'name' => 'Sam Doe']);

    $comments = glsr(ExperimentsController::class)->filterProductCommentsQuery(null, wooCommentQuery([
        'post_id' => $productId,
        'status' => 'hold',
        'type' => 'review',
    ]));

    expect($comments)->toHaveCount(1);
    expect($comments[0]->comment_approved)->toBe('0');
});

test('the import route runs the product review stages and the ratings migration for the WooCommerce sources', function () {
    $stages = apply_filters('site-reviews/import/stages', [], 'woocommerce');
    expect($stages)->toBe([
        1 => \GeminiLabs\SiteReviews\Integrations\WooCommerce\Commands\CountProductReviews::class,
        2 => \GeminiLabs\SiteReviews\Integrations\WooCommerce\Commands\ImportProductReviews::class,
        3 => \GeminiLabs\SiteReviews\Integrations\WooCommerce\Commands\ImportProductReviewsAttachments::class,
        4 => \GeminiLabs\SiteReviews\Integrations\WooCommerce\Commands\ImportProductReviewsCleanup::class,
    ]);
    expect(apply_filters('site-reviews/import/stages', [], 'woocommerce-ratings'))->toBe([
        1 => \GeminiLabs\SiteReviews\Integrations\WooCommerce\Commands\MigrateProductRatings::class,
    ]);
    expect(apply_filters('site-reviews/import/stages', ['csv'], 'csv'))->toBe(['csv']); // another source is left alone
});

test('the ratings migration removes the rated terms of products only, with a join on MySQL and without one on SQLite', function () {
    // The SQLite Database Integration plugin cannot run the joined DELETE (see TablesTest). The
    // join stays for MySQL and MariaDB, where no other form was faster on every version measured.
    global $wpdb;
    $product = createPost(['post_type' => 'product']);
    $post = createPost();
    $rated = ['rated-1' => '900001', 'rated-2' => '900002']; // keyed by name, as the command reads them
    $addTerms = function () use ($post, $product, $wpdb) {
        foreach ([$post, $product] as $objectId) {
            foreach ([900001, 900009] as $ttid) {
                $wpdb->replace($wpdb->term_relationships, ['object_id' => $objectId, 'term_taxonomy_id' => $ttid]);
            }
        }
    };
    $terms = fn () => $wpdb->get_col(
        "SELECT CONCAT(object_id, ':', term_taxonomy_id) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id > 900000 ORDER BY 1"
    );
    $left = ["{$post}:900001", "{$post}:900009", "{$product}:900009"];
    sort($left);
    $command = new MigrateProductRatings(new Request());
    $deleteTerms = protectedMethod(MigrateProductRatings::class, 'deleteTerms');

    $addTerms();
    $statements = sqlStatements(fn () => $deleteTerms->invoke($command, $rated));

    expect($terms())->toBe($left)
        ->and(implode(' ', $statements))->toContain('INNER JOIN');

    $addTerms();
    $statements = sqlStatements(fn () => withSqliteTables(fn () => $deleteTerms->invoke($command, $rated)));

    expect($terms())->toBe($left)
        ->and(implode(' ', $statements))->toContain('DELETE FROM')
        ->and(implode(' ', $statements))->not->toContain('JOIN');
});
