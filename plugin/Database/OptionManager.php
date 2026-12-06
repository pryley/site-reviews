<?php

namespace GeminiLabs\SiteReviews\Database;

use GeminiLabs\SiteReviews\Addons\AddonSettings;
use GeminiLabs\SiteReviews\Addons\Registry;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Helpers\Str;

/**
 * @method array  getArray(string $path = '', $fallback = [])
 * @method bool   getBool(string $path = '', $fallback = false)
 * @method float  getFloat(string $path = '', $fallback = 0.0)
 * @method int    getInt(string $path = '', $fallback = 0)
 * @method string getString(string $path = '', $fallback = '')
 */
class OptionManager
{
    /** @var string[] */
    public const RAW_PATHS = [
        'settings.forms.blacklist.entries',
        'settings.forms.limit_whitelist.email',
        'settings.forms.limit_whitelist.ip_address',
        'settings.forms.limit_whitelist.username',
    ];

    protected bool $saving = false;

    /** @var array<int, array> site ID => settings */
    protected array $settings = [];

    /**
     * @return mixed
     */
    public function __call(string $method, array $args = [])
    {
        if (!str_starts_with($method, 'get')) {
            throw new \BadMethodCallException("Method [$method] does not exist.");
        }
        $cast = strtolower((string) substr($method, 3));
        if (!in_array($cast, ['array', 'bool', 'float', 'int', 'string'])) {
            throw new \BadMethodCallException("Method [$method] does not exist.");
        }
        $path = Arr::getAs('string', $args, 0);
        $fallback = Arr::get($args, 1);
        return call_user_func([$this, 'get'], $path, $fallback, $cast);
    }

    public function all(): array
    {
        $siteId = get_current_blog_id();
        if (empty($this->settings[$siteId])) {
            $this->reload();
        }
        return $this->settings[$siteId];
    }

    /**
     * @deprecated 9.0.0 use optionKey()
     */
    public static function databaseKey(?int $version = null): string // @compat v8
    {
        _deprecated_function(__METHOD__, '9.0.0', 'glsr(OptionManager::class)->optionKey()');
        return glsr(static::class)->optionKey($version);
    }

    public function flushCache(): void
    {
        $options = $this->optionKeys();
        foreach (glsr(Registry::class)->instances() as $addon) {
            $options[] = $addon->storageKey();
        }
        $alloptions = wp_load_alloptions(true);
        $flushed = false;
        foreach (array_unique($options) as $option) {
            wp_cache_delete($option, 'options'); // the single-option cache can hold a stale copy
            if (isset($alloptions[$option])) {
                unset($alloptions[$option]);
                $flushed = true;
            }
        }
        if ($flushed) {
            wp_cache_set('alloptions', $alloptions, 'options');
        }
    }

    /**
     * Forget the loaded settings of the current site so that the next read loads them again.
     */
    public function forget(): void
    {
        unset($this->settings[get_current_blog_id()]);
    }

    /**
     * @param mixed $fallback
     *
     * @return mixed
     */
    public function get(string $path = '', $fallback = '', string $cast = '')
    {
        $settings = $this->all();
        $option = Arr::get($settings, $path, $fallback);
        $path = ltrim(Str::removePrefix($path, 'settings'), '.');
        if (!empty($path)) {
            $hook = 'option/'.str_replace('.', '/', $path);
            $option = glsr()->filter($hook, $option, $settings, $path);
        }
        return Cast::to($cast, $option);
    }

    public function isSaving(): bool
    {
        return $this->saving;
    }

    public function optionKey(?int $version = null): string
    {
        $versions = $this->optionKeys();
        if (null === $version) {
            $version = glsr()->version('major');
        }
        if (array_key_exists($version, $versions)) {
            return $versions[$version];
        }
        return '';
    }

    public function optionKeys(): array
    {
        $keys = [];
        $slug = Str::snakeCase(glsr()->id);
        $version = intval(glsr()->version('major')) + 1;
        while (--$version) {
            if ($version >= 7) {
                $keys[$version] = $slug; // remove version from settings key in versions >= 7.0
            } elseif (1 === $version) {
                $keys[$version] = sprintf('geminilabs_%s_settings', $slug);
            } elseif (2 === $version) {
                $keys[$version] = sprintf('geminilabs_%s-v%s', $slug, $version);
            } else {
                $keys[$version] = sprintf('%s_v%s', $slug, $version);
            }
        }
        return $keys;
    }

    public function previous(): array
    {
        $this->flushCache();
        foreach ($this->optionKeys() as $version => $optionKey) {
            if ($version === intval(glsr()->version('major'))) {
                continue;
            }
            $settings = Arr::consolidate(get_option($optionKey));
            if (!empty(array_filter(Arr::getAs('array', $settings, 'settings')))) {
                return $settings;
            }
        }
        return [];
    }

    public function reload(): array
    {
        $settings = Arr::consolidate($this->wp($this->optionKey(), []));
        if (empty($settings)) {
            delete_option($this->optionKey());
        }
        $settings = glsr(AddonSettings::class)->load($settings);
        $settings = glsr(OptionNormalizer::class)->normalize($settings);
        $this->settings[get_current_blog_id()] = $settings;
        return $settings;
    }

    public function replace(array $settings): bool
    {
        if (empty($settings)) {
            return false;
        }
        $settings = glsr(OptionNormalizer::class)->normalize($settings);
        if (!$this->save($settings)) {
            return false;
        }
        $this->reload();
        return true;
    }

    /**
     * @param mixed $value
     */
    public function set(string $path, $value = ''): bool
    {
        $settings = $this->all();
        $settings = Arr::set($settings, $path, $value);
        $settings = glsr(OptionNormalizer::class)->normalize($settings);
        if (!$this->save($settings)) {
            return false;
        }
        $this->settings[get_current_blog_id()] = $settings;
        return true;
    }

    /**
     * This is used when exporting the settings.
     */
    public function toJson(): string
    {
        $all = $this->all();
        $all['extra'] = glsr()->filterArray('export/settings/extra', []); // allow addons to export additional data
        return (string) wp_json_encode($all,
            \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_HEX_TAG | \JSON_NUMERIC_CHECK | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
        );
    }

    public function updateVersion(): void
    {
        $version = $this->get('version', '0.0.0') ?: '0.0.0'; // empty on a new install
        if (glsr()->version !== $version) {
            $this->set('version', glsr()->version);
            $this->set('version_upgraded_from', $version);
        }
        glsr(AddonSettings::class)->updateVersions();
    }

    /**
     * Run the callback without validating the settings.
     *
     * @return mixed
     */
    public function whileSaving(callable $callback)
    {
        $wasSaving = $this->saving;
        $this->saving = true;
        try {
            return $callback();
        } finally {
            $this->saving = $wasSaving;
        }
    }

    /**
     * @param mixed $fallback
     *
     * @return mixed
     */
    public function wp(string $path, $fallback = '', string $cast = '')
    {
        $option = get_option($path, $fallback);
        return Cast::to($cast, Helper::ifEmpty($option, $fallback, true)); // use strict comparison
    }

    protected function addonSettings(): AddonSettings
    {
        return glsr(AddonSettings::class);
    }

    /**
     * Write the settings to the plugin's option and to each addon's option.
     */
    protected function save(array $settings): bool
    {
        $changed = false;
        $wasSaving = $this->saving; // save() can run inside whileSaving()
        $this->saving = true;
        try {
            $settings = $this->addonSettings()->save($settings, $changed);
            // update_option() returns false when only an addon's option changed
            return update_option($this->optionKey(), $settings, true) || $changed;
        } finally {
            $this->saving = $wasSaving;
        }
    }
}
