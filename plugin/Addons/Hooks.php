<?php

namespace GeminiLabs\SiteReviews\Addons;

use GeminiLabs\SiteReviews\Contracts\PluginContract;
use GeminiLabs\SiteReviews\Hooks\AbstractHooks;

abstract class Hooks extends AbstractHooks
{
    abstract public function app(): PluginContract;

    public function runIntegrations(): void
    {
        $dir = $this->app()->path('plugin/Integrations');
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \DirectoryIterator($dir);
        $namespace = (new \ReflectionClass($this->app()))->getNamespaceName();
        foreach ($iterator as $fileinfo) {
            if (!$fileinfo->isDir() || $fileinfo->isDot()) {
                continue;
            }
            try {
                $hooks = "{$namespace}\Integrations\\{$fileinfo->getBasename()}\Hooks";
                $reflect = new \ReflectionClass($hooks);
                if ($reflect->isInstantiable()) {
                    glsr()->singleton($hooks);
                    add_action('plugins_loaded', fn () => glsr($hooks)->run(), 100); // run integrations late
                    glsr($hooks)->runDeferred();
                }
            } catch (\ReflectionException $e) {
                glsr_log()->error($e->getMessage());
            }
        }
    }

    /**
     * Run the Legacy\Hooks of the addon if it has one.
     */
    public function runLegacy(): void
    {
        $namespace = (new \ReflectionClass($this->app()))->getNamespaceName();
        $hooks = "{$namespace}\Legacy\Hooks";
        if (!class_exists($hooks)) {
            return;
        }
        glsr()->singleton($hooks);
        glsr($hooks)->runDeferred();
        glsr($hooks)->run();
    }

    protected function baseHooks(array $hooks = []): array
    {
        $defaults = [
            ['filterCapabilities', 'site-reviews/capabilities'],
            ['filterConfigPath', 'site-reviews/config'],
            ['filterDocumentation', 'site-reviews/addon/documentation'],
            ['filterFilePaths', 'site-reviews/path', 10, 2],
            ['filterRenderView', "{$this->hookPrefix()}/render/view"],
            ['filterRoles', 'site-reviews/roles'],
            ['filterSettings', 'site-reviews/settings'],
            ['install', "{$this->hookPrefix()}/activated"],
            ['migrateOptions', 'admin_init', 5],
            ['onActivation', 'admin_init'],
            ['onDeactivation', "deactivate_{$this->basename()}"],
            ['onUpgrade', 'admin_init', 11],
            ['registerShortcodes', 'init'],
            ['registerWidgets', 'widgets_init'],
            ['renderSettings', "site-reviews/settings/{$this->slug()}"],
        ];
        $addon = $this->app();
        if (!$addon instanceof Addon || !$addon->hostedBy()) {
            $defaults = array_merge($defaults, $this->pluginHooks());
        }
        return array_merge($defaults, $hooks);
    }

    protected function basename(): string
    {
        return $this->app()->basename;
    }

    /**
     * The prefix of the hooks the addon fires.
     */
    protected function hookPrefix(): string
    {
        return $this->app()->hookPrefix();
    }

    protected function id(): string
    {
        return $this->app()->id;
    }

    /**
     * The hooks for the addon's plugin file and text domain. A hosted addon uses its host's.
     */
    protected function pluginHooks(): array
    {
        return [
            ['filterActionLinks', "plugin_action_links_{$this->basename()}"],
            ['filterGettext', "gettext_{$this->id()}", 10, 2],
            ['filterGettextWithContext', "gettext_with_context_{$this->id()}", 10, 3],
            ['filterNgettext', "ngettext_{$this->id()}", 10, 4],
            ['filterNgettextWithContext', "ngettext_with_context_{$this->id()}", 10, 5],
            ['filterRowMeta', 'plugin_row_meta', 10, 2],
            ['filterTranslationEntries', 'site-reviews/translation/entries'],
            ['filterTranslatorDomains', 'site-reviews/translator/domains'],
            ['registerLanguages', 'after_setup_theme'],
        ];
    }

    protected function postType(): string
    {
        return $this->app()->post_type;
    }

    protected function slug(): string
    {
        return $this->app()->slug;
    }

    protected function type(): string
    {
        return $this->postType(); // @compat
    }
}
