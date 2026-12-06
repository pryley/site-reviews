<?php

namespace GeminiLabs\SiteReviews\Addons;

use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Str;

/**
 * The settings of the registered addons.
 */
class AddonSettings
{
    /**
     * If the stored option holds an addon's settings.
     *
     * @param mixed $stored
     */
    public function hasSettings($stored): bool
    {
        return is_array($stored) && array_key_exists('settings', $stored);
    }

    /**
     * Add the stored settings of each addon to the settings.
     */
    public function load(array $settings): array
    {
        foreach (glsr(Registry::class)->instances() as $addon) {
            if ($addon->hostedBy()) {
                continue; // loaded with its host
            }
            $stored = get_option($addon->storageKey());
            if (!$this->hasSettings($stored)) {
                continue;
            }
            $values = Arr::getAs('array', Arr::consolidate($stored), $addon->storagePath());
            $settings = Arr::set($settings, "settings.{$addon->settingsPath()}", $values);
        }
        return $settings;
    }

    /**
     * The WP option key for an addon's settings.
     */
    public function optionKey(string $addonId): string
    {
        return Str::snakeCase($addonId);
    }

    /**
     * Write each addon's settings to the addon's option and return the settings without them.
     */
    public function save(array $settings, bool &$changed = false): array
    {
        [$settings, $options, $versions] = $this->split($settings);
        if ($this->saveOptions($options, $versions)) {
            $changed = true;
        }
        return $settings;
    }

    /**
     * Record the version of each addon in the addon's option.
     */
    public function updateVersions(): void
    {
        foreach (glsr(Registry::class)->instances() as $addon) {
            if ($addon->hostedBy()) {
                continue; // the host's option holds the version
            }
            $stored = get_option($addon->storageKey());
            if (!$this->hasSettings($stored)) {
                continue; // the option is created when the settings are first saved
            }
            $storedVersion = Arr::getAs('string', $stored, 'version', '0.0.0') ?: '0.0.0';
            if ($addon->version !== $storedVersion) {
                $stored['version'] = $addon->version;
                $stored['version_upgraded_from'] = $storedVersion;
                update_option($addon->storageKey(), $stored, true);
            }
        }
    }

    /**
     * Write the addon options and return if an option changed.
     *
     * @param array<string, array>  $options  option key => option
     * @param array<string, string> $versions option key => addon version
     */
    protected function saveOptions(array $options, array $versions): bool
    {
        $changed = false;
        foreach ($options as $key => $option) {
            $storedVersion = Arr::getAs('string', $option, 'version', '0.0.0') ?: '0.0.0';
            if ($versions[$key] !== $storedVersion) {
                $option['version_upgraded_from'] = $storedVersion; // do this before updateVersions() runs
            }
            $option['version'] = $versions[$key];
            if (update_option($key, $option, true)) {
                $changed = true;
            }
        }
        return $changed;
    }

    /**
     * Separate the addon settings from the core settings and return both with
     * the addon versions.
     *
     * @return array{0: array, 1: array<string, array>, 2: array<string, string>}
     */
    protected function split(array $settings): array
    {
        $options = [];
        $versions = [];
        foreach (glsr(Registry::class)->instances() as $addon) {
            if ($addon->hostedBy()) {
                continue; // saved with its host
            }
            $path = $addon->settingsPath();
            $values = Arr::get($settings, "settings.{$path}", null);
            if (!is_array($values)) {
                continue;
            }
            $key = $addon->storageKey();
            if (!array_key_exists($key, $options)) {
                $stored = get_option($key);
                if (is_array($stored) && !$this->hasSettings($stored)) {
                    continue; // not addon settings
                }
                $options[$key] = Arr::consolidate($stored);
            }
            $options[$key] = Arr::set($options[$key], $addon->storagePath(), $values);
            $versions[$key] = $addon->version;
            $settings = Arr::remove($settings, "settings.{$path}");
        }
        return [$settings, $options, $versions];
    }
}
