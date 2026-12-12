<?php

namespace GeminiLabs\SiteReviews\Integrations\Divi\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ModuleScriptDataDefaults extends AbstractDefaults
{
    public array $casts = [
        'id' => 'string',
        'name' => 'string',
        'selector' => 'string',
    ];

    public array $sanitize = [
        'animation' => 'array-consolidate',
        'attrs' => 'array-consolidate',
        'background' => 'array-consolidate',
        'interactions' => 'array-consolidate',
        'link' => 'array-consolidate',
        'scroll' => 'array-consolidate',
        'sticky' => 'array-consolidate',
    ];

    protected function defaults(): array
    {
        return [
            'animation' => [],
            'attrs' => [],
            'background' => [],
            'elements' => null,
            'id' => '',
            'interactions' => [],
            'link' => [],
            'name' => '',
            'scroll' => [],
            'selector' => '',
            'sticky' => [],
            'storeInstance' => null,
        ];
    }
}
