<?php

namespace GeminiLabs\SiteReviews\Helpers;

class Svg
{
    public static function contents(string $path): string
    {
        $icon = \WP_Icons_Registry::get_instance()->get_registered_icon($path);
        $content = $icon['content'] ?? null;
        if (!is_null($content)) {
            return $content;
        }
        $filename = static::filePath($path);
        if (empty($filename)) {
            glsr_log()->error("Invalid SVG path: $path");
            return '';
        }
        $content = (string) file_get_contents($filename);
        $content = preg_replace('/\s+/', ' ', $content);
        $content = trim($content);
        return $content;
    }

    public static function encoded(string $path, array $attributes = []): string
    {
        $svg = static::get($path, $attributes);
        if (empty($svg)) {
            return '';
        }
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public static function exists(string $path): bool
    {
        return !empty(static::filePath($path));
    }

    public static function filePath(string $path): string
    {
        $basedir = dirname(plugin_dir_path(glsr()->file));
        $filename = $path;
        if (!str_starts_with($filename, $basedir)) {
            $filename = glsr()->path($path);
        }
        if (!file_exists($filename)) {
            // glsr_log()->error("Invalid SVG path: $filename");
            return '';
        }
        $check = wp_check_filetype($filename, [
            'svg' => 'image/svg+xml',
        ]);
        if ('svg' !== $check['ext'] || 'image/svg+xml' !== $check['type']) {
            // glsr_log()->error("Invalid SVG file: $filename");
            return '';
        }
        return $filename;
    }

    public static function get(string $path, array $attributes = []): string
    {
        $content = static::contents($path);
        if (empty($content)) {
            return '';
        }
        $processor = new \WP_HTML_Tag_Processor($content);
        $processor->next_tag(['tag_name' => 'svg']);
        $style = $processor->get_attribute('style');
        $value = empty($style) ? 'pointer-events: none;' : $style.'; pointer-events: none;';
        $processor->set_attribute('style', $value);
        if (!empty($attributes)) {
            foreach ($attributes as $attribute => $value) {
                if ('class' === $attribute) {
                    $processor->add_class($value);
                    continue;
                }
                if ('size' === $attribute && is_numeric($value)) {
                    $size = absint($value);
                    $processor->set_attribute('height', (string) $size);
                    $processor->set_attribute('width', (string) $size);
                    continue;
                }
                if ('style' === $attribute) {
                    $style = $processor->get_attribute('style');
                    $value = rtrim((string) $style, ';').'; '.$value;
                }
                $processor->set_attribute($attribute, $value);
            }
        }
        return $processor->get_updated_html();
    }
}
