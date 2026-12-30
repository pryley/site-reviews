<?php

use GeminiLabs\SiteReviews\Integrations\Avada\Controller as AvadaController;
use GeminiLabs\SiteReviews\Integrations\Elementor\Controller as ElementorController;
use GeminiLabs\SiteReviews\Integrations\WPBakery\Controller as WPBakeryController;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;

uses()->group('plugin');

/*
 * The lists a page builder's controls search: assigned posts, users, terms and reviews.
 */

test('elementor\'s lists answer a user who can edit posts and nobody else', function () {
    $postId = createPost(['post_title' => 'A page to assign']);
    $data = ['option' => 'assigned_posts', 'search' => 'A page to assign', 'shortcode' => 'site_reviews'];
    $controller = glsr(ElementorController::class);

    wp_set_current_user(createUser(['role' => 'subscriber']));
    expect($controller->queryAjaxControlOptions($data))->toBe([])
        ->and($controller->queryAjaxControlSelected($data + ['include' => $postId]))->toBe([]);

    wp_set_current_user(createUser(['role' => 'editor']));
    expect(array_column($controller->queryAjaxControlOptions($data)['results'], 'id'))->toContain($postId);
});

test('avada\'s list rows hold a title as text', function () {
    $rows = protectedMethod(AvadaController::class, 'searchResults')
        ->invoke(glsr(AvadaController::class), [12 => 'Tom "the cat" & co']);

    expect($rows)->toBe([['id' => 12, 'text' => 'Tom &quot;the cat&quot; &amp; co']]);
});

test('a wpbakery label is escaped only before WPBakery 9.0, which prints it as html', function () {
    $label = protectedMethod(WPBakeryController::class, 'label')
        ->invoke(glsr(WPBakeryController::class), 'ID: 12 - Tom "the cat"');
    $isEscaped = version_compare(WPB_VC_VERSION, '9.0', '<'); // the stub holds the version of its WPBakery

    expect($label)->toBe($isEscaped ? 'ID: 12 - Tom &quot;the cat&quot;' : 'ID: 12 - Tom "the cat"');
});
