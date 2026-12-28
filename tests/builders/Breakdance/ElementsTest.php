<?php

use Breakdance\Elements\PresetSections\PresetSectionsController;
use GeminiLabs\SiteReviews\Integrations\Breakdance\Hooks;

use function Breakdance\BreakdanceOxygen\Strings\__bdox;
use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The four elements in a real Breakdance: loaded from the plugin's folder by its Element Studio
 * and rendered from a post's tree by its renderer. The stub declares Breakdance\Elements\Element
 * and the register functions without their bodies, so in the main suite no element class is
 * loaded and nothing renders.
 */

beforeEach(function () {
    resetPluginState();
});

/**
 * Save a tree with one element on a post and render the post, as Breakdance does on the frontend.
 */
function breakdanceRender(string $elementClass, array $properties = []): string
{
    $postId = createPost();
    $tree = [
        'root' => [
            'id' => 1,
            'data' => ['type' => 'root', 'properties' => null],
            'children' => [[
                'id' => 100,
                'data' => ['type' => $elementClass, 'properties' => $properties ?: null],
                'children' => [],
            ]],
        ],
    ];
    \Breakdance\Data\set_meta($postId, __bdox('_meta_prefix').'data', ['tree_json_string' => wp_json_encode($tree)]);
    return (string) \Breakdance\Render\render($postId);
}

dataset('elements', [
    'site_review' => ['GLSR_Breakdance\SiteReview', 'breakdance-site-review'],
    'site_reviews' => ['GLSR_Breakdance\SiteReviews', 'breakdance-site-reviews'],
    'site_reviews_form' => ['GLSR_Breakdance\SiteReviewsForm', 'breakdance-site-reviews-form'],
    'site_reviews_summary' => ['GLSR_Breakdance\SiteReviewsSummary', 'breakdance-site-reviews-summary'],
]);

test('the integration reads the version of Breakdance', function () {
    $hooks = glsr(Hooks::class);

    expect(protectedMethod(Hooks::class, 'isInstalled')->invoke($hooks))->toBeTrue()
        ->and(protectedMethod(Hooks::class, 'version')->invoke($hooks))->toBe(__BREAKDANCE_VERSION)
        ->and(protectedMethod(Hooks::class, 'isVersionSupported')->invoke($hooks))->toBeTrue();
});

test('breakdance loads the element from the folder of the plugin', function (string $elementClass, string $className) {
    expect(\Breakdance\Elements\get_element_classnames())->toContain($elementClass)
        ->and($elementClass::category())->toBe('site-reviews')
        ->and($elementClass::className())->toBe($className)
        ->and($elementClass::slug())->toBe($elementClass)
        ->and($elementClass::template())->toBe('%%SSR%%');
})->with('elements');

test('breakdance has the category and the presets of the plugin', function () {
    expect(\Breakdance\Elements\get_element_categories())->toContain(['slug' => 'site-reviews', 'label' => 'Site Reviews'])
        ->and(PresetSectionsController::getInstance()->presets)->toHaveKeys(['GLSR\ButtonDesign', 'GLSR\FormDesign']);
});

test('the element gets its content and design sections', function (string $elementClass) {
    $content = array_column($elementClass::contentControls(), 'slug');
    $design = array_column($elementClass::designControls(), 'slug');

    expect($content)->toBe(['general', 'advanced'])
        ->and($design)->toContain('general');
})->with('elements');

test('the presets add the button section to the reviews and the form section to the form', function () {
    expect(array_column(\GLSR_Breakdance\SiteReviews::designControls(), 'slug'))->toBe(['general', 'load_more_button'])
        ->and(array_column(\GLSR_Breakdance\SiteReviewsForm::designControls(), 'slug'))->toBe(['general', 'form']);
});

test('breakdance renders the element from the tree of a post', function (string $elementClass, string $className) {
    createReview(['rating' => 5, 'title' => 'A real Breakdance']);

    $html = breakdanceRender($elementClass);

    expect($html)->toStartWith("<div class='breakdance'><div class=\"{$className}-")
        ->and($html)->toContain("-100 {$className}\">") // the id of the element in the tree
        ->and($html)->toContain('data-from="breakdance"');
})->with('elements');

test('a hide option of the element hides that part of the review', function () {
    createReview(['rating' => 5, 'title' => 'A real Breakdance']);
    $hideTitle = ['content' => ['hide' => ['hide' => ['title' => true]]]];

    expect(breakdanceRender('GLSR_Breakdance\SiteReviews'))->toContain('A real Breakdance')
        ->and(breakdanceRender('GLSR_Breakdance\SiteReviews', $hideTitle))->not->toContain('A real Breakdance');
});
