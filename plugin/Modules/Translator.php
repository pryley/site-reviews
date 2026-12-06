<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Helpers\Text;

class Translator
{
    public function translate(string $original, string $domain, array $args): string
    {
        $domains = glsr()->filterArray('translator/domains', [glsr()->id]);
        if (!in_array($domain, $domains)) {
            return $original;
        }
        $args = $this->normalizeTranslationArgs($args);
        $strings = $this->getTranslationStrings($args['single'], $args['plural']);
        if (empty($strings)) {
            return $original;
        }
        $string = current($strings);
        return 'plural' === $string['type']
            ? $this->translatePlural($domain, $string, $args)
            : $this->translateSingle($domain, $string, $args);
    }

    /**
     * Used when search/replacing a default text-domain translation.
     */
    public function getTranslation(array $args): string
    {
        $args = $this->normalizeTranslationArgs($args);
        return get_translations_for_domain(glsr()->id)->translate_plural($args['single'], $args['plural'], $args['number']);
    }

    protected function getTranslationStrings(string $single, string $plural): array
    {
        $strings = glsr(Translation::class)->strings();
        if (empty($strings)) {
            return [];
        }
        $single = Text::decode($single);
        $plural = Text::decode($plural);
        return array_filter($strings, fn ($string) => $string['s1'] === $single && $string['p1'] === $plural);
    }

    protected function normalizeTranslationArgs(array $args): array
    {
        $defaults = [
            'context' => '',
            'number' => 1,
            'plural' => '',
            'single' => '',
        ];
        return shortcode_atts($defaults, $args);
    }

    protected function translatePlural(string $domain, array $string, array $args): string
    {
        if (!empty($string['s2'])) {
            $args['single'] = $string['s2'];
        }
        if (!empty($string['p2'])) {
            $args['plural'] = $string['p2'];
        }
        return get_translations_for_domain($domain)->translate_plural(
            $args['single'],
            $args['plural'],
            $args['number'],
            $args['context']
        );
    }

    protected function translateSingle(string $domain, array $string, array $args): string
    {
        if (!empty($string['s2'])) {
            $args['single'] = $string['s2'];
        }
        return get_translations_for_domain($domain)->translate(
            $args['single'],
            $args['context']
        );
    }
}
