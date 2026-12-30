<?php

namespace GeminiLabs\SiteReviews\Addons;

use GeminiLabs\SiteReviews\Contracts\PluginContract;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;

/**
 * The addons registered with the plugin.
 */
class Registry
{
    /** @var array<string, string> addon id => addon class */
    protected array $addons = [];

    /** @var array<array{addon: string, host: ?PluginContract}> */
    protected array $queued = [];

    /**
     * @return array<string, string> addon id => addon class
     */
    public function all(): array
    {
        return $this->addons;
    }

    /**
     * @return class-string|null
     */
    public function get(string $addonId): ?string
    {
        return $this->addons[$addonId] ?? null;
    }

    /**
     * @return array<string, Addon> addon slug => addon
     */
    public function instances(): array
    {
        $addons = [];
        foreach (array_keys($this->addons) as $addonId) {
            $addon = glsr($addonId);
            if ($addon instanceof Addon) {
                $addons[$addon->slug] = $addon;
            }
        }
        return $addons;
    }

    /**
     * Register an addon or queue it while "site-reviews/premium/register" runs.
     */
    public function register(string $addon, ?PluginContract $host = null): void
    {
        if (doing_action(glsr()->id.'/premium/register')) {
            $this->queued[] = compact('addon', 'host');
            return;
        }
        $entry = $this->entry($addon, $host);
        if (empty($entry)) {
            return;
        }
        if ($this->isReplaced($entry)) {
            return;
        }
        $this->recordReplacements($entry);
        $this->start($entry);
    }

    public function registerQueued(): void
    {
        $entries = [];
        foreach ($this->queued as $queued) {
            $entry = $this->entry($queued['addon'], $queued['host']);
            if (!empty($entry)) {
                $entries[] = $entry;
            }
        }
        $this->queued = [];
        foreach ($this->resolveQueue($entries) as $entry) {
            $this->start($entry);
        }
    }

    /**
     * The registration record of an addon.
     *
     * @return array{}|array{
     *     addon: string,
     *     host: ?PluginContract,
     *     id: string,
     *     licensed: bool,
     *     replaces: string[], // the ids of the replaced addons
     *     supported: bool, // if this version of Site Reviews supports the addon
     * }
     */
    protected function entry(string $addon, ?PluginContract $host): array
    {
        try {
            $reflection = new \ReflectionClass($addon);
        } catch (\ReflectionException $e) {
            glsr_log()->error("Attempted to register an invalid addon [$addon]");
            return [];
        }
        $addonId = $reflection->getConstant('ID');
        $file = dirname(dirname($reflection->getFileName()));
        $file = trailingslashit($file).$addonId.'.php';
        if (!file_exists($file)) {
            if (!$host instanceof PluginContract) {
                glsr_log()->error("Attempted to register an invalid addon [$addonId].");
                return [];
            }
            $file = $host->file; // hosted addon
        }
        $pluginData = get_file_data($file, [
            'version_required' => 'GLSR requires at least',
            'version_unsupported' => 'GLSR unsupported version',
        ], 'plugin');
        return [
            'addon' => $addon,
            'host' => $host,
            'id' => $addonId,
            'licensed' => true === $reflection->getConstant('LICENSED'),
            'replaces' => Arr::consolidate($reflection->getConstant('REPLACES')),
            'supported' => Helper::isVersion(glsr()->version, '>=', $pluginData['version_required'])
                && Helper::isVersion(glsr()->version, '<', $pluginData['version_unsupported']),
        ];
    }

    /**
     * @param array{host: ?PluginContract, id: string}                           $entry
     * @param array<int, array{id: string, replaces: string[], supported: bool}> $queued
     */
    protected function hasPendingReplacement(int $index, array $entry, array $queued): bool
    {
        foreach ($queued as $otherIndex => $other) {
            if ($otherIndex === $index || !$other['supported'] || $this->isHostedBy($entry, $other['id'])) {
                continue;
            }
            if (in_array($entry['id'], $other['replaces'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array{host: ?PluginContract} $entry
     */
    protected function isHostedBy(array $entry, string $addonId): bool
    {
        return $entry['host'] instanceof PluginContract && $entry['host']->id === $addonId;
    }

    /**
     * @param array{host: ?PluginContract, id: string} $entry
     */
    protected function isReplaced(array $entry): bool
    {
        $replacedBy = glsr()->retrieveAs('array', 'replacedBy', [])[$entry['id']] ?? '';
        return '' !== $replacedBy && !$this->isHostedBy($entry, $replacedBy);
    }

    /**
     * Record this addon as the replacement of other addons.
     *
     * @param array{id: string, replaces: string[], supported: bool} $entry
     */
    protected function recordReplacements(array $entry): void
    {
        if (!$entry['supported']) {
            return;
        }
        $replacedBy = glsr()->retrieveAs('array', 'replacedBy', []);
        foreach ($entry['replaces'] as $addonId) {
            if (!isset($replacedBy[$addonId])) {
                glsr()->append('replacedBy', $entry['id'], $addonId);
            }
        }
    }

    /**
     * The queued addons that are not replaced.
     *
     * @param array<int, array{
     *     addon: string,
     *     host: ?PluginContract,
     *     id: string,
     *     licensed: bool,
     *     replaces: string[],
     *     supported: bool
     * }> $entries
     *
     * @return array<int, array{
     *     addon: string,
     *     host: ?PluginContract,
     *     id: string,
     *     licensed: bool,
     *     replaces: string[],
     *     supported: bool
     * }>
     */
    protected function resolveQueue(array $entries): array
    {
        $undecided = $entries;
        $starting = [];
        while (!empty($undecided)) {
            $free = array_filter($undecided,
                fn ($entry, $index) => !$this->hasPendingReplacement($index, $entry, $undecided),
                \ARRAY_FILTER_USE_BOTH
            );
            if (empty($free)) {
                // use the first when two replace each other
                $free = array_slice($undecided, 0, 1, true);
            }
            foreach ($free as $index => $entry) {
                $this->recordReplacements($entry);
                $starting[$index] = $entry;
                unset($undecided[$index]);
            }
            foreach ($undecided as $index => $entry) {
                if ($this->isReplaced($entry)) {
                    unset($undecided[$index]);
                }
            }
        }
        ksort($starting); // start the addons in the order they registered
        return $starting;
    }

    /**
     * Initialize the addon.
     *
     * @param array{
     *     addon: string,
     *     host: ?PluginContract,
     *     id: string,
     *     licensed: bool,
     *     supported: bool
     * } $entry
     */
    protected function start(array $entry): void
    {
        if ($entry['licensed']) {
            // do this before the supported check
            glsr()->append('licensed', $entry['addon'], $entry['id']);
        }
        if (!$entry['supported']) {
            return;
        }
        $addon = $entry['addon'];
        $host = $entry['host'];
        $this->addons[$entry['id']] = $addon;
        glsr()->singleton($addon); // this goes first!
        $parameters = [];
        if ($host instanceof PluginContract) {
            $parameters = ['host' => $host];
            if ($host instanceof Addon) {
                $host->markAsHost();
            }
        }
        $instance = glsr()->make($addon, $parameters);
        // instances built with parameters are not auto-cached
        glsr()->alias($addon, $instance);
        glsr()->alias($entry['id'], $instance);
        glsr(OptionManager::class)->forget(); // do this before the addon reads its settings
        $instance->init();
        glsr()->append('addons', $instance->version, $instance->id);
        glsr(OptionManager::class)->forget(); // reload the settings view
    }
}
