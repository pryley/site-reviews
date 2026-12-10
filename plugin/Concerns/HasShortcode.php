<?php

namespace GeminiLabs\SiteReviews\Concerns;

use GeminiLabs\SiteReviews\Contracts\PluginContract;
use GeminiLabs\SiteReviews\Contracts\ShortcodeContract;

trait HasShortcode
{
    /** @var array<class-string, ShortcodeContract> */
    private static array $shortcode_instances = [];

    public function app(): PluginContract
    {
        return glsr();
    }

    abstract public static function shortcodeClass(): string;

    public static function shortcodeInstance(): ShortcodeContract
    {
        return self::$shortcode_instances[static::class] ??= glsr(static::shortcodeClass());
    }
}
