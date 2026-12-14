<?php

namespace GeminiLabs\SiteReviews\Licensing\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;
use GeminiLabs\SiteReviews\Helper;

class VersionDefaults extends AbstractDefaults
{
    public array $casts = [
        'banners' => 'array',
        'contributors' => 'array',
        'faq' => 'array',
        'icons' => 'array',
        'screenshots' => 'array',
        'sections' => 'array',
        'tags' => 'array',
        'translations' => 'array',
        'warnings' => 'array',
    ];

    public array $mapped = [
        'new_version' => 'version',
    ];

    public array $sanitize = [
        'donate_link' => 'url',
        'download_link' => 'url',
        'homepage' => 'url',
        'last_updated' => 'date',
        'license' => 'text',
        'msg' => 'text',
        'name' => 'text',
        'new_version' => 'version',
        'package' => 'url',
        'requires' => 'version',
        'requires_php' => 'version',
        'short_description' => 'text',
        'slug' => 'slug',
        'stable_tag' => 'version',
        'stable_version' => 'version',
        'tested' => 'version',
        'upgrade_notice' => 'text-html:a',
        'url' => 'url',
        'version' => 'version',
    ];

    protected function defaults(): array
    {
        return [
            'banners' => [],
            'contributors' => [],
            'donate_link' => '',
            'download_link' => '',
            'faq' => [],
            'homepage' => '',
            'icons' => [],
            'last_updated' => '',
            'license' => '',
            'msg' => '',
            'name' => '',
            'new_version' => '',
            'package' => '',
            'requires' => '',
            'requires_php' => '',
            'screenshots' => [],
            'sections' => [],
            'short_description' => '',
            'slug' => '',
            'stable_tag' => '',
            'stable_version' => '',
            'tags' => [],
            'tested' => '',
            'translations' => [],
            'upgrade_notice' => '',
            'url' => '',
            'warnings' => [],
        ];
    }

    protected function finalize(array $values = []): array
    {
        global $wp_version;
        if (empty($wp_version)) {
            $wp_version = get_bloginfo('version');
        }
        $tested = Helper::version($values['tested'], 'minor');
        $wp = Helper::version($wp_version, 'minor');
        if (Helper::isVersion($tested, '=', $wp)) {
            $values['tested'] = $wp_version;
        }
        return $values;
    }
}
