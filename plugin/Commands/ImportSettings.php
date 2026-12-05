<?php

namespace GeminiLabs\SiteReviews\Commands;

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Migrate;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Upload;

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
        $settings = glsr(OptionManager::class)->normalize($data);
        glsr(OptionManager::class)->replace($settings);
        glsr()->action('import/settings/extra', Arr::consolidate($data['extra'] ?? [])); // @compat for legacy Review Notifications addon
        glsr(Migrate::class)->runAll(); // migrate the imported settings
        return true;
    }

    /**
     * The labels of the settings that exceed their key's allowed size.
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
