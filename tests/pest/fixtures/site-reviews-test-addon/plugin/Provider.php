<?php

namespace GeminiLabs\SiteReviews\TestAddon;

use GeminiLabs\SiteReviews\Application as CoreApplication;
use GeminiLabs\SiteReviews\Contracts\ProviderContract;

class Provider implements ProviderContract
{
    public function register(CoreApplication $app): void
    {
        $app->store('test-addon/hooks-ran', has_filter('site-reviews/addon/documentation'));
        $app->store('test-addon/provided', true);
    }
}
