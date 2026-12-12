<?php

namespace GeminiLabs\SiteReviews\Integrations\Divi\Defaults;

use GeminiLabs\SiteReviews\Defaults\AbstractDefaults;

class ModuleStylesDefaults extends AbstractDefaults
{
    public array $casts = [
        'baseOrderClass' => 'string',
        'id' => 'string',
        'name' => 'string',
        'orderClass' => 'string',
        'orderIndex' => 'int',
        'wrapperOrderClass' => 'string',
    ];

    public array $sanitize = [
        'attrs' => 'array-consolidate',
        'defaultPrintedStyleAttrs' => 'array-consolidate',
        'settings' => 'array-consolidate',
        'styles' => 'array-consolidate',
    ];

    protected function defaults(): array
    {
        return [
            'attrs' => [],
            'baseOrderClass' => '',
            'defaultPrintedStyleAttrs' => [],
            'elements' => null,
            'id' => '',
            'name' => '',
            'orderClass' => '',
            'orderIndex' => 1,
            'settings' => [],
            'storeInstance' => null,
            'styles' => [],
            'wrapperOrderClass' => '',
        ];
    }
}
