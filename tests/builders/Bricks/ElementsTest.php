<?php

use GeminiLabs\SiteReviews\Integrations\Bricks\Controller;
use GeminiLabs\SiteReviews\Integrations\Bricks\Elements\BricksSiteReview;
use GeminiLabs\SiteReviews\Integrations\Bricks\Elements\BricksSiteReviews;
use GeminiLabs\SiteReviews\Integrations\Bricks\Elements\BricksSiteReviewsForm;
use GeminiLabs\SiteReviews\Integrations\Bricks\Elements\BricksSiteReviewsSummary;
use GeminiLabs\SiteReviews\Integrations\Bricks\Hooks;
use GeminiLabs\SiteReviews\Tests\InteractsWithAjax;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

uses(InteractsWithAjax::class);

/*
 * The four elements in a real Bricks: registered, loaded and rendered by Bricks' own classes.
 * The stub declares Bricks\Element without a body, so in the main suite an element has no root
 * tag, no base controls and no settings filter, and nothing renders.
 */

beforeEach(function () {
    resetPluginState();
});

function bricksRender(string $name, array $settings = []): string
{
    return (string) \Bricks\Frontend::render_element([
        'id' => 'glsrxx',
        'name' => $name,
        'settings' => $settings,
    ]);
}

dataset('elements', [
    'site_review' => ['site_review', BricksSiteReview::class, 'bricks-site-review'],
    'site_reviews' => ['site_reviews', BricksSiteReviews::class, 'bricks-site-reviews'],
    'site_reviews_form' => ['site_reviews_form', BricksSiteReviewsForm::class, 'bricks-site-reviews-form'],
    'site_reviews_summary' => ['site_reviews_summary', BricksSiteReviewsSummary::class, 'bricks-site-reviews-summary'],
]);

test('the integration reads the version of Bricks from its theme', function () {
    $hooks = glsr(Hooks::class);

    expect(protectedMethod(Hooks::class, 'isInstalled')->invoke($hooks))->toBeTrue()
        ->and(protectedMethod(Hooks::class, 'version')->invoke($hooks))->toBe(BRICKS_VERSION)
        ->and(protectedMethod(Hooks::class, 'isVersionSupported')->invoke($hooks))->toBeTrue();
});

test('bricks registers the element as the class of the plugin', function (string $name, string $className) {
    $element = \Bricks\Elements::$elements[$name];

    expect($element['class'])->toBe($className)
        ->and($element['label'])->not->toBe('');
})->with('elements');

test('bricks loads the controls of the element beside its own', function (string $name) {
    \Bricks\Elements::load_element($name);
    $element = \Bricks\Elements::$elements[$name];

    expect($element['category'])->toBe('site-reviews')
        ->and(array_keys($element['controlGroups']))->toContain('general')
        ->and(array_keys($element['controlGroups']))->toContain('_layout') // one of Bricks' groups
        ->and($element['controls'])->toHaveKey('_margin'); // one of Bricks' controls
    foreach ($element['controls'] as $key => $control) {
        if (!str_starts_with($key, '_')) {
            expect(array_keys($element['controlGroups']))->toContain($control['group'] ?? 'general');
        }
    }
})->with('elements');

test('bricks gets a checkbox for each hide option and a search for the assigned posts', function () {
    \Bricks\Elements::load_element('site_reviews');
    $controls = \Bricks\Elements::$elements['site_reviews']['controls'];

    expect($controls)->not->toHaveKey('hide')
        ->and($controls['hide_title']['type'])->toBe('checkbox')
        ->and($controls['assigned_posts']['optionsAjax'])->toBe(['action' => 'bricks_glsr_assigned_posts'])
        ->and($controls['assigned_posts']['multiple'])->toBeTrue();
});

test('bricks renders the element inside its root tag', function (string $name, string $className, string $wrapper) {
    createReview(['rating' => 5, 'title' => 'A real Bricks']);

    $html = bricksRender($name);

    expect($html)->toStartWith("<div id=\"brxe-glsrxx\" data-script-id=\"glsrxx\" class=\"brxe-{$name}\">")
        ->and($html)->toContain("class=\"{$wrapper}")
        ->and($html)->toContain('glsr-');
})->with('elements');

test('a ticked hide checkbox hides that part of the review', function () {
    createReview(['rating' => 5, 'title' => 'A real Bricks']);

    expect(bricksRender('site_reviews'))->toContain('A real Bricks')
        ->and(bricksRender('site_reviews', ['hide_title' => true]))->not->toContain('A real Bricks');
});

test('a post chosen in the search control assigns the reviews shown', function () {
    $postId = createPost();
    createReview(['assigned_posts' => $postId, 'rating' => 5, 'title' => 'Assigned review']);
    createReview(['rating' => 5, 'title' => 'Other review']);

    $html = bricksRender('site_reviews', ['assigned_posts' => ["id::{$postId}"]]);

    expect($html)->toContain('Assigned review')
        ->and($html)->not->toContain('Other review');
});

test('a colour setting adds its class to the element', function () {
    createReview(['rating' => 5]);

    expect(bricksRender('site_reviews'))->not->toContain('has-rating-color')
        ->and(bricksRender('site_reviews', ['style_rating_color' => ['hex' => '#ff0000']]))->toContain('has-rating-color');
});

test('the form\'s submit button gets the button classes of Bricks', function () {
    $html = bricksRender('site_reviews_form', ['style_button_preset' => 'primary']);

    expect($html)->toContain('<button type="submit" class="bricks-background-primary bricks-button glsr-button"');
});

test('bricks lists the elements in its theme styles', function () {
    $groups = \Bricks\Theme_Styles::get_control_groups();
    \Bricks\Theme_Styles::set_controls();

    expect($groups['site-reviews'])->toBe(['isParent' => true, 'title' => 'Site Reviews'])
        ->and($groups['site_reviews']['parent'])->toBe('site-reviews')
        ->and(array_keys(\Bricks\Theme_Styles::$controls['site_reviews']))->toContain('style_rating_color')
        ->and(\Bricks\Theme_Styles::$controls['site_reviews']['style_rating_color']['group'])->toBe('site_reviews');
});

test('bricks names the element category in the builder', function () {
    expect(\Bricks\Builder::i18n()['site-reviews'])->toBe('Site Reviews');
});

test('the review search answers a request that Bricks accepts', function () {
    $review = createReview(['rating' => 5, 'title' => 'Searchable']);
    wp_set_current_user(createUser(['role' => 'administrator']));
    $_REQUEST['nonce'] = wp_create_nonce('bricks-nonce-builder');
    $this->setUpAjax();

    $response = $this->jsonSentBy(fn () => glsr(Controller::class)->searchPostId());
    $this->tearDownAjax();

    expect($response['success'])->toBeTrue()
        ->and($response['data'])->toHaveKey("id::{$review->ID}");
});

test('the review search refuses a request without the nonce of Bricks', function () {
    createReview(['rating' => 5]);
    wp_set_current_user(createUser(['role' => 'administrator']));
    $this->setUpAjax();

    $response = $this->jsonSentBy(fn () => glsr(Controller::class)->searchPostId());
    $this->tearDownAjax();

    expect($response)->toBe(['success' => false, 'data' => 'verify_nonce: "bricks-nonce-builder" is invalid.']);
});
