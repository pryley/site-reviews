<?php

namespace GeminiLabs\SiteReviews\Commands;

use GeminiLabs\SiteReviews\Database\OptionNormalizer;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Notice;

class ValidateSettings extends AbstractCommand
{
    public array $options;
    protected array $input;
    protected bool $isImport;

    /**
     * @param array $options  the saved settings merged with the input
     * @param array $input    the posted or imported values
     * @param bool  $isImport if the input is an import
     */
    public function __construct(array $options, array $input, bool $isImport = false)
    {
        $this->input = $input;
        $this->isImport = $isImport;
        $this->options = $options;
    }

    public function handle(): void
    {
        $this->normalizeMessageFallbacks();
        $this->normalizeMultiValues();
        $this->sanitizeSettings();
        $this->sanitizeStrings();
    }

    protected function missingPlaceholders(array $string): array
    {
        $missing = [];
        foreach (['%d', '%s'] as $needle) {
            foreach (['s', 'p'] as $form) { // singular and plural
                $original = $string[$form.'1'] ?? '';
                $custom = $string[$form.'2'] ?? '';
                if (str_contains($original, $needle) && !str_contains($custom, $needle)) {
                    $missing[$needle][] = $custom;
                }
            }
        }
        return $missing;
    }

    /**
     * Restore the default message when a posted message is empty.
     */
    protected function normalizeMessageFallbacks(): void
    {
        $general = $this->input('settings.general');
        if (empty($general)) {
            return;
        }
        $defaults = glsr()->defaults()['settings']['general'];
        foreach (['notification_message', 'request_verification_message'] as $message) {
            if ('' === trim($general[$message] ?? '')) {
                $this->options['settings']['general'][$message] = $defaults[$message];
            }
        }
    }

    /**
     * Ensure empty array fields are always saved as an array.
     */
    protected function normalizeMultiValues(): void
    {
        foreach (glsr()->settings() as $key => $field) {
            if ('checkbox' !== ($field['type'] ?? '') && !str_starts_with($field['sanitizer'], 'array-')) {
                continue;
            }
            $section = substr($key, 0, (int) strrpos($key, '.'));
            if (empty($this->input($section))) {
                continue;
            }
            if ($this->isImport && null === Arr::get($this->input, $key, null)) {
                continue; // the import doesn't have this setting
            }
            $this->options = Arr::set($this->options, $key, Arr::get($this->input, $key, []));
        }
    }

    /**
     * The posted or imported values of a section.
     */
    protected function input(string $section): array
    {
        return Arr::consolidate(Arr::get($this->input, $section));
    }

    /**
     * Sanitize every setting.
     */
    protected function sanitizeSettings(): void
    {
        $strings = $this->input('settings.strings');
        if (!empty($strings)) {
            $this->options['settings']['strings'] = $strings; // replace the saved strings
        }
        $this->options = glsr(OptionNormalizer::class)->sanitize($this->options);
    }

    /**
     * Add an error notice for each Custom Text string that is missing a placeholder.
     */
    protected function sanitizeStrings(): void
    {
        if (empty($this->input('settings.strings'))) {
            return;
        }
        $missing = [];
        foreach (Arr::consolidate($this->options['settings']['strings'] ?? []) as $string) {
            $missing = array_merge_recursive($missing, $this->missingPlaceholders($string));
        }
        foreach ($missing as $needle => $values) {
            glsr(Notice::class)->addError(
                /* translators: %s: the missing placeholder tag */
                sprintf(_x('You forgot to include the %s placeholder tags in your Custom Text.', 'admin-text', 'site-reviews'), "<code>{$needle}</code>"),
                array_map('esc_html', $values)
            );
        }
    }
}
