<?php

namespace GeminiLabs\SiteReviews\Integrations\Divi\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ModuleClassnamesDefaults extends AbstractDefaults
{
    public array $casts = [
        'name' => 'string',
    ];

    public array $sanitize = [
        'attrs' => 'array-consolidate',
    ];

    protected function defaults(): array
    {
        return [
            'attrs' => [],
            'classnamesInstance' => null,
            'name' => '',
        ];
    }
}
