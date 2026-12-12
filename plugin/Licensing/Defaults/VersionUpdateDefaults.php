<?php

namespace GeminiLabs\SiteReviews\Licensing\Defaults;

use GeminiLabs\SiteReviews\Addons\UpdateNotice;
use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;
use GeminiLabs\SiteReviews\Helper;

class VersionUpdateDefaults extends AbstractDefaults
{
    public array $casts = [
        'banners' => 'array',
        'icons' => 'array',
        'translations' => 'array',
    ];

    public array $mapped = [
        'new_version' => 'version',
    ];

    public array $sanitize = [
        'id' => 'slug',
        'license_renewal_url' => 'url',
        'license_status' => 'key',
        'package' => 'url',
        'replaced_by' => 'slug',
        'replaced_by_name' => 'text',
        'replaced_by_url' => 'url',
        'requires' => 'version',
        'requires_php' => 'version',
        'slug' => 'slug',
        'tested' => 'version',
        'upgrade_notice' => 'text',
        'url' => 'url',
        'version' => 'version',
    ];

    protected function defaults(): array
    {
        return [
            'banners' => '',
            'icons' => '',
            'id' => '',
            'license_renewal_url' => '',
            'license_status' => '',
            'package' => '',
            'replaced_by' => '', // the slug of the plugin that replaces a retired addon
            'replaced_by_name' => '',
            'replaced_by_url' => '',
            'requires' => '',
            'requires_php' => '',
            'slug' => '',
            'tested' => '',
            'translations' => '',
            'upgrade_notice' => '',
            'url' => '',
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
        if (version_compare($tested, $wp, '=')) {
            $values['tested'] = $wp_version;
        }
        if (empty($values['package'])) {
            $licenseNotice = (new UpdateNotice($values['license_status']))->text();
            $values['upgrade_notice'] = trim(sprintf('‼️ %s %s',
                $licenseNotice,
                $values['upgrade_notice']
            ));
        }
        return $values;
    }
}
