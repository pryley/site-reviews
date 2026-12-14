<?php

namespace GeminiLabs\SiteReviews\Licensing\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;
use GeminiLabs\SiteReviews\Helper;

class VersionDetailsDefaults extends AbstractDefaults
{
    public array $casts = [
        'autoupdate' => 'bool',
        'banners' => 'array',
        'sections' => 'array',
    ];

    public array $mapped = [
        'new_version' => 'version',
    ];

    public array $sanitize = [
        'author' => 'text-html:a',
        'download_link' => 'url',
        'homepage' => 'url',
        'last_updated' => 'date',
        'name' => 'text',
        'requires' => 'version',
        'requires_php' => 'version',
        'slug' => 'text',
        'tested' => 'version',
        'version' => 'version',
    ];

    protected function defaults(): array
    {
        return [
            'author' => '',
            'autoupdate' => true,
            'banners' => [],
            'download_link' => '',
            'homepage' => '',
            'last_updated' => '',
            'name' => '',
            'requires' => '',
            'requires_php' => '',
            'sections' => [],
            'slug' => '',
            'tested' => '',
            'version' => '',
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
