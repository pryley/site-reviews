<?php

namespace GeminiLabs\SiteReviews\Licensing\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class DeactivateLicenseDefaults extends AbstractDefaults
{
    public array $casts = [
        'success' => 'bool',
    ];

    public array $sanitize = [
        'checksum' => 'text',
        'expires' => 'date',
        'item_name' => 'slug',
        'license' => 'slug',
    ];

    protected function defaults(): array
    {
        return [
            'checksum' => '',
            'expires' => '',
            'item_name' => '',
            'license' => '',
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
        }
        return $values;
    }
}
