<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Contracts\PluginContract;
use GeminiLabs\SiteReviews\Defaults\AbstractDefaults as Defaults;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Str;

class FieldRuleDefaults extends Defaults
{
    public array $casts = [
        'parameters' => 'array',
    ];

    public array $enums = [
        'rule' => [
            'accepted', 'between', 'email', 'max', 'min', 'number', 'regex', 
            'required', 'tel', 'url',
        ],
    ];

    public array $sanitize = [
        'rule' => 'attr',
    ];

    protected function defaults(): array
    {
        return [
            'parameters' => [],
            'rule' => '',
        ];
    }

    protected function finalize(array $values = []): array
    {
        $parameters = $values['parameters'] ?? [];
        $parameters = array_filter($parameters, fn ($val) => !Helper::isEmpty($val));
        $parameters = array_map(fn ($val) => is_numeric($val) ? intval($val) : $val, $parameters);
        $values['parameters'] = $parameters;
        return $values;
    }
}
