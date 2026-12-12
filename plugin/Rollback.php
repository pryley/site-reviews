<?php

namespace GeminiLabs\SiteReviews;

class Rollback
{
    /**
     * If this is WordPress's update-plugin ajax request for this plugin.
     */
    public function isUpdateRequest(): bool
    {
        $plugin = plugin_basename(sanitize_text_field((string) Helper::input(\INPUT_POST, 'plugin')));
        return wp_doing_ajax()
            && 'update-plugin' === Helper::input(\INPUT_POST, 'action')
            && glsr()->basename === $plugin;
    }

    public function rollbackData(string $version): array
    {
        set_transient(glsr()->prefix.'rollback_version', $version, \MINUTE_IN_SECONDS);
        return [
            'data' => [
                '_ajax_nonce' => wp_create_nonce('updates'),
                'action' => 'update-plugin',
                'plugin' => glsr()->basename,
                'slug' => glsr()->id,
            ],
            'url' => glsr_admin_url('welcome'),
        ];
    }
}
