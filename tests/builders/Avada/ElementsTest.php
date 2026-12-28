<?php

use GeminiLabs\SiteReviews\Integrations\Avada\Hooks;

use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The four elements in a real Avada with its Fusion Builder and Fusion Core plugins. The stub
 * declares Fusion_Element and the fusion_builder_*() functions without their bodies, so in the
 * main suite nothing is mapped, no stylesheet is collected and no element is turned on.
 */

beforeEach(function () {
    resetPluginState();
});

dataset('elements', [
    'site_review' => ['site_review', 'assets/blocks/site_review/style-index.css'],
    'site_reviews' => ['site_reviews', 'assets/blocks/site_reviews/style-index.css'],
    'site_reviews_form' => ['site_reviews_form', 'assets/blocks/site_reviews_form/style-index.css'],
    'site_reviews_summary' => ['site_reviews_summary', 'assets/blocks/site_reviews_summary/style-index.css'],
]);

test('the integration reads the version of the Fusion Builder plugin', function () {
    $hooks = glsr(Hooks::class);

    expect(protectedMethod(Hooks::class, 'isInstalled')->invoke($hooks))->toBeTrue()
        ->and(protectedMethod(Hooks::class, 'version')->invoke($hooks))->toBe(FUSION_BUILDER_VERSION)
        ->and(protectedMethod(Hooks::class, 'isVersionSupported')->invoke($hooks))->toBeTrue();
});

test('fusion builder collects the stylesheet of the element', function (string $tag, string $stylesheet) {
    expect(FusionBuilder()->element_css_files)->toContain(glsr()->path($stylesheet));
})->with('elements');

test('fusion builder maps the element with the parameters of the plugin', function (string $tag) {
    global $all_fusion_builder_elements;
    FusionBuilder()->do_fusion_builder_wp_loaded(); // as it does on an editor screen

    $element = $all_fusion_builder_elements[$tag];

    expect($element['shortcode'])->toBe($tag)
        ->and($element['name'])->not->toBe('')
        ->and($element['params']['from']['type'])->toBe('hidden')
        ->and($element['params']['from']['value'])->toBe('avada');
    foreach ($element['params'] as $name => $param) {
        expect($param['param_name'])->toBe($name)
            ->and($param['type'])->not->toBe('');
    }
})->with('elements');

test('fusion builder lists the element with the plugin\'s icon', function (string $tag) {
    FusionBuilder()->do_fusion_builder_wp_loaded();

    $elements = apply_filters('fusion_builder_plugin_elements', []);

    expect($elements[$tag]['name'])->toContain('<svg')
        ->and($elements[$tag]['shortcode'])->toBe($tag);
})->with('elements');

test('activating the plugin turns its elements on in the Fusion Builder settings', function () {
    update_option('fusion_builder_settings', ['fusion_elements' => ['fusion_text']]);

    do_action('site-reviews/activated');

    expect(get_option('fusion_builder_settings')['fusion_elements'])->toBe([
        'fusion_text',
        'site_review',
        'site_reviews',
        'site_reviews_form',
        'site_reviews_summary',
    ]);
});

test('the form\'s submit button gets the button classes of Avada', function () {
    $html = do_shortcode('[site_reviews_form from="avada"]');

    expect($html)->toContain('<button type="submit" class="fusion-button fusion-button-default fusion-button-default-size fusion-button-default-span fusion-button-default-type glsr-button"');
});

test('the widgets are left out when the request is not from the Avada editor', function () {
    expect(is_fusion_editor())->toBeFalse()
        ->and(apply_filters('site-reviews/register/widgets', true))->toBeFalse();
});
