<?php

namespace GeminiLabs\SiteReviews\Database;

use GeminiLabs\SiteReviews\Addons\AddonSettings;
use GeminiLabs\SiteReviews\Addons\Registry;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Html\Kses;
use GeminiLabs\SiteReviews\Modules\Sanitizer;

/**
 * Sanitizes the settings and fills in their defaults.
 */
class OptionNormalizer
{
    /** @var array<string, array<string, string[]>> */
    protected const ALLOWED_HTML = [
        'a' => [
            'class' => [],
            'href' => [],
            'target' => [],
        ],
        'span' => [
            'class' => [],
        ],
    ];

    /**
     * @var bool if the settings are being sanitized
     */
    protected static bool $sanitizing = false;

    public function clean(array $data): array
    {
        $settings = $this->kses($this->sanitizeWhenReady($data));
        if (!empty(glsr()->settings)) { // calling settings() here would loop
            $savedSettings = $settings;
            $defaults = glsr()->defaults();
            $defaults = Arr::flatten($defaults);
            $settings = Arr::flatten($settings);
            $settings = shortcode_atts($defaults, $settings);
            $settings = Arr::unflatten($settings);
            $settings = $this->restoreOrphanedSettings($settings, $savedSettings);
        }
        return $settings;
    }

    public function mergeDefaults(array $defaults): void
    {
        $manager = glsr(OptionManager::class);
        $saved = Arr::consolidate($manager->wp(glsr(OptionManager::class)->optionKey(), []));
        // addon settings are stored in other options
        $saved = glsr(AddonSettings::class)->load($saved);
        $defaults = Arr::flatten(Arr::getAs('array', $defaults, 'settings'));
        $settings = Arr::flatten(Arr::getAs('array', $saved, 'settings'));
        if (empty($defaults) || empty(array_diff_key($defaults, $settings))) {
            return;
        }
        $settings = shortcode_atts($defaults, $settings);
        $merged = $saved;
        $merged['settings'] = Arr::unflatten($settings);
        $merged = $this->restoreOrphanedSettings($merged, $saved);
        $manager->replace($merged);
    }

    public function normalize(array $data = []): array
    {
        $settings = $this->kses($this->sanitizeWhenReady($data));
        if (!empty(glsr()->settings)) { // calling settings() here would loop
            $defaults = glsr()->defaults();
            $defaults = Arr::flatten($defaults);
            $settings = Arr::flatten($settings);
            $settings = $this->removeEmptyGroups($settings, $defaults);
            $settings = wp_parse_args($settings, $defaults);
            $settings = Arr::unflatten($settings);
        }
        return $settings;
    }

    public function sanitize(array $settings): array
    {
        if (static::$sanitizing) {
            return $settings;
        }
        static::$sanitizing = true;
        try {
            $missing = new \stdClass(); // tells a missing value from null
            $chains = [];
            $values = [];
            foreach (glsr()->settings() as $path => $setting) {
                $value = Arr::get($settings, $path, $missing);
                if ($missing === $value || $value === $setting['default']) {
                    continue;
                }
                $chains[$path] = $setting['sanitizer'];
                $values[$path] = $value;
            }
            foreach ((new Sanitizer($values, $chains))->run() as $path => $value) {
                $settings = Arr::set($settings, $path, $value);
            }
            if (isset($settings['settings']['strings'])) {
                $settings['settings']['strings'] = $this->sanitizeStrings(Arr::consolidate($settings['settings']['strings']));
            }
            return $settings;
        } finally {
            static::$sanitizing = false;
        }
    }

    /**
     * Sanitize the Custom Text strings.
     */
    public function sanitizeStrings(array $strings): array
    {
        $sanitized = [];
        foreach ($strings as $string) {
            if (!is_array($string) || !is_string($string['s1'] ?? null)) {
                continue;
            }
            foreach (['id', 'p1', 'p2', 's2'] as $key) {
                if (array_key_exists($key, $string) && !is_string($string[$key])) {
                    $string[$key] = is_scalar($string[$key]) ? (string) $string[$key] : '';
                }
            }
            foreach (['p2', 's2'] as $key) {
                if (isset($string[$key])) {
                    $string[$key] = glsr(Kses::class)->filter($string[$key], static::ALLOWED_HTML);
                }
            }
            $sanitized[] = $string;
        }
        return $sanitized;
    }

    /**
     * Keep only the tags allowed in a post in each string setting.
     */
    protected function kses(array $data): array
    {
        $data = Arr::flatten($data);
        array_walk($data, function (&$value, $path) {
            if (is_string($value) && !in_array($path, OptionManager::RAW_PATHS, true)) {
                $value = glsr(Kses::class)->filter($value, wp_kses_allowed_html('post'));
            }
        });
        $data = Arr::unflatten($data);
        return $data;
    }

    /**
     * The settings without the groups saved as an empty array.
     */
    protected function removeEmptyGroups(array $settings, array $defaults): array
    {
        $parents = [];
        foreach (array_keys($defaults) as $key) {
            while (false !== ($pos = strrpos($key, '.'))) {
                $key = substr($key, 0, $pos);
                $parents[$key] = true;
            }
        }
        foreach ($settings as $key => $value) {
            // check for an empty group that has defaults
            if ([] === $value && isset($parents[$key])) {
                unset($settings[$key]);
            }
        }
        return $settings;
    }

    /**
     * Restore the saved settings that have no default.
     */
    protected function restoreOrphanedSettings(array $settings, array $saved): array
    {
        $defaults = glsr()->defaults();
        $settings = Arr::set($settings, 'settings.strings', Arr::get($saved, 'settings.strings', []));
        foreach (['addons', 'integrations', 'licenses'] as $group) {
            $orphans = array_diff_key(
                Arr::getAs('array', $saved, "settings.{$group}"),
                Arr::getAs('array', $defaults, "settings.{$group}")
            );
            foreach ($orphans as $key => $value) {
                $settings['settings'][$group][$key] = $value;
            }
        }
        foreach (glsr(Registry::class)->instances() as $slug => $addon) {
            if (!$addon->isHost()) {
                continue;
            }
            // keep the saved settings of a disabled feature
            $savedTree = Arr::flatten(Arr::getAs('array', $saved, "settings.{$slug}"));
            $defaultTree = Arr::flatten(Arr::getAs('array', $defaults, "settings.{$slug}"));
            $savedTree = $this->removeEmptyGroups($savedTree, $defaultTree);
            foreach (array_diff_key($savedTree, $defaultTree) as $path => $value) {
                $settings = Arr::set($settings, "settings.{$slug}.{$path}", $value);
            }
        }
        return $settings;
    }

    /**
     * Sanitize the settings once the settings config is built.
     */
    protected function sanitizeWhenReady(array $data): array
    {
        if (empty(glsr()->settings)) { // calling settings() here would loop
            return $data;
        }
        return $this->sanitize($data);
    }
}
