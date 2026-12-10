<?php

namespace GeminiLabs\SiteReviews\Commands\Import;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Commands\ValidateSettings;
use GeminiLabs\SiteReviews\Concerns\Upload;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Database\OptionNormalizer;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Migrate;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Modules\Sanitizer;

class ImportSettings extends AbstractCommand
{
    use Upload;

    public function handle(): void
    {
        $this->fail();
        if (!$file = $this->getImportFile('application/json')) {
            return;
        }
        if (!$data = $this->getImportFileData($file)) {
            return;
        }
        if (!$this->import($data)) {
            return;
        }
        $this->pass();
        glsr(Notice::class)->addSuccess(
            _x('Settings imported.', 'admin-text', 'site-reviews')
        );
    }

    protected function extractKnownSettings(array $normalized, array $data): array
    {
        $settings = [];
        foreach (array_keys(glsr()->settings()) as $path) {
            if (null !== Arr::get($data, $path, null)) {
                $settings = Arr::set($settings, $path, Arr::get($normalized, $path));
            }
        }
        if (isset($data['settings']['strings'])) {
            $settings = Arr::set($settings, 'settings.strings', Arr::get($normalized, 'settings.strings', []));
        }
        return $settings;
    }

    protected function import(array $data): bool
    {
        $tooLong = $this->tooLong($data);
        if (!empty($tooLong)) {
            glsr(Notice::class)->addError(sprintf(
                /* translators: %s: the labels of the settings */
                _x('The file could not be imported. These settings are too long: %s', 'admin-text', 'site-reviews'),
                wp_sprintf('%l', $tooLong)
            ));
            return false;
        }
        if (isset($data['version'])) { // don't import version
            $data['version'] = glsr(OptionManager::class)->get('version');
        }
        if (isset($data['version_upgraded_from'])) { // don't import version_upgraded_from
            $data['version_upgraded_from'] = glsr(OptionManager::class)->get('version_upgraded_from');
        }
        $normalized = glsr(OptionNormalizer::class)->normalize($data);
        $settings = $this->extractKnownSettings($normalized, $data);
        $command = new ValidateSettings($normalized, $settings, true);
        $command->handle();
        $options = glsr()->filterArray('settings/sanitize', $command->options, $settings);
        glsr(OptionManager::class)->replace($options);
        glsr()->action('settings/updated', $options, $settings);
        glsr()->action('import/settings/extra', Arr::consolidate($data['extra'] ?? [])); // @compat for legacy Review Notifications
        glsr(Migrate::class)->runAll(); // migrate the imported settings
        return true;
    }

    /**
     * The labels of the settings that exceed their allowed size.
     *
     * @return string[]
     */
    protected function tooLong(array $data): array
    {
        $labels = [];
        $sanitizer = glsr(Sanitizer::class);
        foreach (glsr()->settings() as $path => $setting) {
            $value = Arr::get($data, $path, null);
            if (null === $value) {
                continue;
            }
            if ($sanitizer->isOverLimit($value, (string) ($setting['sanitizer'] ?? ''))) {
                $labels[] = wp_strip_all_tags((string) ($setting['label'] ?? $path));
            }
        }
        return $labels;
    }
}
