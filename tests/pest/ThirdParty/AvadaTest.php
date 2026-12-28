<?php

use GeminiLabs\SiteReviews\Integrations\Avada\Elements\FusionSiteReviews;

/*
 * When the Avada elements are mapped.
 *
 * In wp-admin Avada fires fusion_builder_before_init from its constructor on after_setup_theme,
 * before the shortcodes are registered on init. A control built then gets no options from
 * ShortcodeOptionManager::hide(), and the Hide control turns into a Yes/No toggle. Avada fires
 * fusion_builder_wp_loaded on wp_loaded in wp-admin and right after fusion_builder_before_init
 * in the Live Editor, so both builders map the elements after init.
 */

test('avada maps an element on fusion_builder_wp_loaded', function () {
    FusionSiteReviews::registerElement();

    expect(has_action('fusion_builder_wp_loaded'))->toBeTrue()
        ->and(has_action('fusion_builder_before_init'))->toBeFalse();
});
