<?php

namespace GeminiLabs\SiteReviews\Controllers;

use GeminiLabs\SiteReviews\Addons\AddonSettings;
use GeminiLabs\SiteReviews\Commands\ValidateSettings;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Database\OptionNormalizer;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Notice;

class SettingsController extends AbstractController
{
    /**
     * @action admin_init
     */
    public function registerSettings(): void
    {
        register_setting(glsr()->id, glsr(OptionManager::class)->optionKey(), [
            'default' => glsr()->defaults(),
            'sanitize_callback' => [$this, 'sanitizeSettingsCallback'],
            'type' => 'array',
        ]);
    }

    /**
     * @param mixed $input
     *
     * @see registerSettings
     */
    public function sanitizeSettingsCallback($input): array
    {
        glsr(OptionManager::class)->flushCache(); // flush settings cache before updating
        $input = Arr::consolidate($input);
        if (!array_key_exists('settings', $input)) {
            return $input;
        }
        if (glsr(OptionManager::class)->isSaving()) {
            return $input;
        }
        $options = array_replace_recursive(glsr(OptionManager::class)->all(), [
            'settings' => $input['settings'],
        ]);
        $command = new ValidateSettings($options, $input);
        $this->execute($command);
        $options = glsr()->filterArray('settings/sanitize', $command->options, $input);
        $options = glsr(OptionNormalizer::class)->sanitize($options);
        if (filter_input(\INPUT_POST, 'option_page') === glsr()->id) {
            glsr(Notice::class)->addSuccess(_x('Settings updated.', 'admin-text', 'site-reviews'));
        }
        glsr(Notice::class)->store(); // store the notices before the page reloads
        glsr()->action('settings/updated', $options, $input);
        return glsr(AddonSettings::class)->save($options); // save addon settings to their own options
    }
}
