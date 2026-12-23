<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Contracts\PluginContract;
use GeminiLabs\SiteReviews\Contracts\TemplateContract;
use GeminiLabs\SiteReviews\Helpers\Arr;

class Template implements TemplateContract
{
    /**
     * A {tag} or a {{ tag }}. Its name is the second group.
     */
    protected const TAG_PATTERN = '~(?:<(script|style)\b[^>]*>.*?</\1\s*>|\{\{\{[^{}]*\}\}\})(*SKIP)(*FAIL)' // skip scripts, styles and {{{ data.x }}}
        .'|(?|\{\{\s*([^\s{}]+)\s*\}\}|\{([^\s{}]+)\})~is';

    public function app(): PluginContract
    {
        return glsr();
    }

    public function build(string $templatePath, array $data = [], bool $minify = false): string
    {
        $data = $this->normalize($data);
        $path = str_replace('templates/', '', $templatePath);
        $template = $this->app()->build($templatePath, $data);
        $template = $this->convertTags($template); // do this before the filters
        $template = $this->app()->filterString("build/template/{$path}", $template, $data);
        $template = $this->interpolate($template, $path, $data);
        $template = $this->app()->filterString('rendered/template', $template, $templatePath, $data);
        $template = $this->app()->filterString("rendered/template/{$path}", $template, $data);
        if ($minify) {
            return $this->minify($template);
        }
        return $template;
    }

    public function interpolate(string $template, string $templatePath, array $data = []): string
    {
        $context = $this->normalizeContext(Arr::get($data, 'context', []));
        $context = $this->app()->filterArray("interpolate/{$templatePath}", $context, $template, $data);
        return $this->interpolateContext($template, $context);
    }

    public function interpolateContext(string $text, array $context = []): string
    {
        if (empty(trim($text))) {
            return '';
        }
        if (empty($context)) {
            return trim($text); // the editors build templates without a context
        }
        return trim($this->replaceTags($text, function (string $name, string $tag) use ($context): string {
            if (array_key_exists($name, $context)) {
                return (string) $context[$name];
            }
            return $this->isTagName($name) ? '' : $tag;
        }));
    }

    /**
     * The HTML without the space between tags.
     */
    public function minify(string $html): string
    {
        $html = trim($html);
        return preg_replace('/>\s+</u', '><', $html) ?? $html;
    }

    public function render(string $templatePath, array $data = []): void
    {
        echo $this->build($templatePath, $data);
    }

    public function renderMultiple(string $templatePath, array $dataArr): void
    {
        foreach ($dataArr as $data) {
            if (is_array($data)) {
                $this->render($templatePath, $data);
            }
        }
    }

    /**
     * Write each {{ tag }} of a template as {tag}.
     */
    protected function convertTags(string $template): string
    {
        return $this->replaceTags($template,
            fn (string $name, string $tag): string => $this->isTagName($name) ? '{'.$name.'}' : $tag
        );
    }

    protected function isTagName(string $name): bool
    {
        return 1 === preg_match('/^[a-z0-9_-]+$/', $name);
    }

    protected function normalize(array $data): array
    {
        $arrayKeys = ['context', 'globals'];
        $data = wp_parse_args($data, array_fill_keys($arrayKeys, []));
        foreach ($arrayKeys as $key) {
            if (!is_array($data[$key])) {
                $data[$key] = [];
            }
        }
        return $data;
    }

    protected function normalizeContext(array $context): array
    {
        $context = Arr::flatten($context);
        $context = array_filter($context, fn ($value) => !is_array($value) && !is_object($value));
        return array_map(fn ($value) => (string) $value, $context);
    }

    /**
     * @param callable(string, string): string $callback Takes the name of a tag and the tag as it's written
     */
    protected function replaceTags(string $text, callable $callback): string
    {
        return preg_replace_callback(static::TAG_PATTERN,
            fn (array $matches): string => $callback($matches[2], $matches[0]),
            $text
        ) ?? $text;
    }
}
