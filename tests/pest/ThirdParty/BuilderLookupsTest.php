<?php

use GeminiLabs\SiteReviews\Integrations\Elementor\Controller as ElementorController;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createUser;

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
