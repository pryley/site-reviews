<?php

namespace GeminiLabs\SiteReviews\TestAddon\Legacy;

use GeminiLabs\SiteReviews\Hooks\AbstractHooks;

/**
 * The legacy hooks of the test addon, which record if the addon's hooks were registered before them.
 */
class Hooks extends AbstractHooks
{
    public function run(): void
    {
        $ranFirst = !has_filter('site-reviews/settings');
        add_filter('site-reviews-test-addon/legacy/ran-first', fn () => $ranFirst);
    }
}
