<?php

namespace GeminiLabs\SiteReviews\Licensing\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ActivateLicenseDefaults extends AbstractDefaults
{
    public array $casts = [
        'activations_left' => 'int',
        'license_limit' => 'int',
        'lifetime' => 'bool',
        'site_count' => 'int',
        'success' => 'bool',
    ];

    public array $sanitize = [
        'checksum' => 'text',
        'error' => 'slug',
        'expires' => 'text',
        'item_name' => 'slug',
        'license' => 'slug',
    ];

    protected function defaults(): array
    {
        return [
            'activations_left' => 0,
            'checksum' => '',
            'error' => '',
            'expires' => '',
            'item_name' => '',
            'license' => '',
            'license_limit' => 0,
            'lifetime' => false,
            'site_count' => 0,
            'success' => false,
        ];
    }

    protected function normalize(array $values = []): array
    {
        if (empty($values['expires'])) {
            return $values;
        }
        if ('lifetime' === $values['expires']) {
            $values['expires'] = date('Y-m-d H:i:s', strtotime('+10 years'));
            $values['lifetime'] = true;
        }
        return $values;
    }
}
