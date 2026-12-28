<?php

use GeminiLabs\SiteReviews\Database\Query;

use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createTerm;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

uses()->group('plugin');

beforeEach(fn () => resetPluginState());

test('the reviews of an email address are returned one page at a time', function () {
    $first = createReview(['email' => 'jane@example.org']);
    $second = createReview(['email' => 'jane@example.org']);
    $third = createReview(['email' => 'jane@example.org']);
    createReview(['email' => 'john@example.org']);
    $query = glsr(Query::class);

    $pageOne = $query->reviewsByEmail('jane@example.org', 2, 1);
    $pageTwo = $query->reviewsByEmail('jane@example.org', 2, 2);

    expect(array_values(wp_list_pluck($pageOne, 'ID')))->toBe([$first->ID, $second->ID])
        ->and(array_values(wp_list_pluck($pageTwo, 'ID')))->toBe([$third->ID])
        ->and($query->reviewsByEmail('nobody@example.org', 2, 1))->toBe([]);
});

test('term taxonomy ids resolve to the term ids of review categories only', function () {
    $categoryId = createTerm(['taxonomy' => glsr()->taxonomy]);
    $tagId = createTerm();
    $categoryTTId = (int) get_term($categoryId, glsr()->taxonomy)->term_taxonomy_id;
    $tagTTId = (int) get_term($tagId, 'post_tag')->term_taxonomy_id;
    $query = glsr(Query::class);

    expect($query->termIds([$categoryTTId, $tagTTId, $categoryTTId]))->toBe([$categoryId])
        ->and($query->termIds([]))->toBe([]);
});

test('the term meta rows of a key are counted among the review categories only', function () {
    $categoryId = createTerm(['taxonomy' => glsr()->taxonomy]);
    $tagId = createTerm();
    $query = glsr(Query::class);

    expect($query->termMetaCount('term_priority'))->toBe(0);

    update_term_meta($categoryId, 'term_priority', 5);
    update_term_meta($tagId, 'term_priority', 5);

    expect($query->termMetaCount('term_priority'))->toBe(1);
});
