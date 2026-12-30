<?php

namespace GeminiLabs\SiteReviews\TestAddon;

use GeminiLabs\SiteReviews\Addons\Hooks as AddonHooks;
use GeminiLabs\SiteReviews\Contracts\PluginContract;

class Hooks extends AddonHooks
{
    /** @var mixed the Enabled setting as run() read it */
    public static $enabledAtRun;

    public function app(): PluginContract
    {
        return glsr(Application::class);
    }

    public function run(): void
    {
        static::$enabledAtRun = $this->app()->option('enabled');
        $this->hook(Controller::class, $this->baseHooks());
    }
}
