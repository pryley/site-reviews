<?php

use ET\Builder\VisualBuilder\Assets\PackageBuildManager;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Integrations\Divi\Controller;
use GeminiLabs\SiteReviews\Integrations\Divi\Hooks;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The four modules in a real Divi 5: registered as blocks, rendered by Divi's Module class and
 * bundled for its visual builder. The stub declares the ET\Builder classes without their
 * bodies, so in the main suite no module is registered and nothing renders.
 */

beforeEach(function () {
    resetPluginState();
});

/**
 * Render a module in a section, row and column, as Divi saves a layout.
 */
function diviRender(string $blockName, array $attrs = []): string
{
    $module = sprintf('<!-- wp:%s %s /-->', $blockName, wp_json_encode((object) $attrs));
    return do_blocks(
        '<!-- wp:divi/placeholder --><!-- wp:divi/section --><!-- wp:divi/row --><!-- wp:divi/column -->'.
        $module.
        '<!-- /wp:divi/column --><!-- /wp:divi/row --><!-- /wp:divi/section --><!-- /wp:divi/placeholder -->'
    );
}

dataset('modules', [
    'glsr-divi/form' => ['glsr-divi/form', 'glsr_divi_form'],
    'glsr-divi/review' => ['glsr-divi/review', 'glsr_divi_review'],
    'glsr-divi/reviews' => ['glsr-divi/reviews', 'glsr_divi_reviews'],
    'glsr-divi/summary' => ['glsr-divi/summary', 'glsr_divi_summary'],
]);

test('the integration reads the version of Divi from its theme', function () {
    $hooks = glsr(Hooks::class);

    expect(protectedMethod(Hooks::class, 'isInstalled')->invoke($hooks))->toBeTrue()
        ->and(protectedMethod(Hooks::class, 'version')->invoke($hooks))->toBe(ET_BUILDER_VERSION)
        ->and(protectedMethod(Hooks::class, 'isNextVersion')->invoke($hooks))->toBeTrue()
        ->and(et_builder_d5_enabled())->toBeTrue();
});

test('divi registers the module as a block', function (string $blockName) {
    $blockType = \WP_Block_Type_Registry::get_instance()->get_registered($blockName);

    expect($blockType->category)->toBe('module')
        ->and($blockType->title)->not->toBe('')
        ->and($blockType->render_callback)->toBeCallable();
})->with('modules');

test('divi renders the module inside its module wrapper', function (string $blockName, string $moduleClass) {
    createReview(['rating' => 5, 'title' => 'A real Divi']);

    $html = diviRender($blockName);

    expect($html)->toContain("<div class=\"{$moduleClass}_0 {$moduleClass} et_pb_bg_layout_light et_pb_module\">")
        ->and($html)->toContain('class="glsr');
})->with('modules');

test('a hide option of the module hides that part of the review', function () {
    createReview(['rating' => 5, 'title' => 'A real Divi']);
    $hideTitle = ['shortcode' => ['advanced' => ['hide' => ['desktop' => ['value' => [['value' => 'title']]]]]]];

    expect(diviRender('glsr-divi/reviews'))->toContain('A real Divi')
        ->and(diviRender('glsr-divi/reviews', $hideTitle))->not->toContain('A real Divi');
});

test('the text options of the module add the text classes of Divi', function () {
    createReview(['rating' => 5]);
    $text = ['module' => ['advanced' => ['text' => ['text' => ['desktop' => ['value' => ['color' => 'dark', 'orientation' => 'center']]]]]]];

    $html = diviRender('glsr-divi/reviews', $text);

    expect($html)->toContain('et_pb_text_align_center')
        ->and($html)->toContain('et_pb_bg_layout_dark');
});

test('a page with a module asks Divi for the styles of its button, gallery and search', function () {
    $content = '<!-- wp:glsr-divi/reviews /-->';

    expect(apply_filters('divi_frontend_assets_dynamic_assets_required_module_assets', [], $content))->toBe([]);

    glsr(OptionManager::class)->set('settings.general.style', 'divi');

    expect(apply_filters('divi_frontend_assets_dynamic_assets_required_module_assets', [], $content))
        ->toBe(['divi/button', 'divi/gallery', 'divi/search']);
});

// Keep this test last: et_core_is_fb_enabled() remembers a true answer for the rest of the run.
test('the visual builder gets the bundles of the plugin and the stylesheet of each module', function () {
    $postId = createPost();
    update_post_meta($postId, '_et_pb_use_builder', 'on');
    $GLOBALS['post'] = get_post($postId);
    $_GET['et_fb'] = '1';
    wp_set_current_user(createUser(['role' => 'administrator']));

    foreach (['site_review', 'site_reviews', 'site_reviews_form', 'site_reviews_summary'] as $folder) {
        // the reset between tests drops the handles that WordPress registered on init
        $file = glsr()->path("assets/blocks/{$folder}/block.json");
        register_block_style_handle(['file' => $file] + wp_json_file_decode($file, ['associative' => true]), 'style');
    }

    glsr(Controller::class)->enqueueNextBundledAssets();

    foreach ([
        'site-reviews/divi/builder-bundle',
        'site-reviews/divi/builder-vb-bundle',
        'site-reviews-form-style',
        'site-reviews-review-style',
        'site-reviews-reviews-style',
        'site-reviews-summary-style',
    ] as $name) {
        expect(PackageBuildManager::get_package_build($name))->not->toBeEmpty();
    }
});
