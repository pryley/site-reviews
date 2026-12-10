<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Modules\Sanitizers\AbstractSanitizer;
use GeminiLabs\SiteReviews\Modules\Sanitizers\AbstractStringSanitizer;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeTextPlain;

class Sanitizer
{
    public array $sanitizers;
    public array $values;

    public function __construct(array $values = [], array $sanitizers = [])
    {
        $this->sanitizers = $this->buildSanitizers($sanitizers);
        $this->values = $values;
    }

    public function __call(string $method, array $args)
    {
        $value = array_shift($args);
        $className = $this->classFor(Str::dashcase(Str::removePrefix($method, 'sanitize')));
        return (new $className($value, $args, $this->values))->run();
    }

    /**
     * The resolved class of a sanitizer.
     */
    public function classFor(string $sanitizer): string
    {
        $className = Helper::buildClassName(['sanitize', $sanitizer], 'Modules\Sanitizers');
        $className = glsr()->filterString("sanitizer/{$sanitizer}", $className);
        if (is_a($className, AbstractSanitizer::class, true)) {
            return $className;
        }
        static $logged = []; // once per name per request
        if (!isset($logged[$sanitizer])) {
            $logged[$sanitizer] = true;
            glsr_log()->error("Sanitizer [{$sanitizer}] not found.");
        }
        return SanitizeTextPlain::class;
    }

    /**
     * If a value runs past the allowed size limit of a sanitizer.
     *
     * @param mixed $value
     */
    public function isOverLimit($value, string $sanitizer): bool
    {
        [$name, $args] = $this->parsed($sanitizer);
        $className = $this->classFor($name);
        return (new $className($value, $args))->isOverLimit();
    }

    /**
     * The maximum number of characters allowed by the sanitizer.
     */
    public function maxLength(string $sanitizer): int
    {
        [$name, $args] = $this->parsed($sanitizer);
        $className = $this->classFor($name);
        if (is_a($className, AbstractStringSanitizer::class, true)) {
            return (new $className('', $args))->maxLength();
        }
        return 0;
    }

    public function run(): array
    {
        $results = $this->values;
        foreach ($this->values as $key => $value) {
            if (!array_key_exists($key, $this->sanitizers)) {
                continue;
            }
            foreach ($this->sanitizers[$key] as $sanitizer) {
                $args = $sanitizer['args'];
                $className = $sanitizer['sanitizer'];
                $value = (new $className($value, $args, $this->values))->run();
            }
            $results[$key] = $value;
        }
        return $results;
    }

    protected function buildSanitizer(string $sanitizer): array
    {
        [$name, $args] = $this->parsed($sanitizer);
        return [
            'args' => $args,
            'sanitizer' => $this->classFor($name),
        ];
    }

    protected function buildSanitizers(array $sanitizers): array
    {
        foreach ($sanitizers as $key => $value) {
            $values = array_map('trim', explode('|', (string) $value));
            $methods = array_filter($values, fn (string $method) => '' !== $method);
            $sanitizers[$key] = [];
            foreach ($methods ?: [''] as $sanitizer) { // '' will fallback to default sanitizer
                $sanitizers[$key][] = $this->buildSanitizer($sanitizer);
            }
        }
        return $sanitizers;
    }

    /**
     * The name and the arguments of a sanitizer.
     *
     * @return array{0: string, 1: array}
     */
    protected function parsed(string $sanitizer): array
    {
        [$name, $args] = array_pad(explode(':', $sanitizer, 2), 2, '');
        $name = trim($name);
        $args = trim($args);
        return [$name, 'regex' === $name ? [$args] : explode(',', $args)];
    }
}
