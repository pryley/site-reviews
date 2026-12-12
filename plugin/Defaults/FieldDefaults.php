<?php

namespace GeminiLabs\SiteReviews\Defaults;

class FieldDefaults extends AbstractDefaults
{
    public array $casts = [
        'checked' => 'bool',
        'multiple' => 'bool',
        'required' => 'bool',
        'selected' => 'bool',
        'text' => 'string',
    ];

    public array $sanitize = [
        'after' => 'text-html:a,br,code,span',
        'class' => 'attr-class',
        'conditions' => 'conditions',
        'description' => 'text-html:a,br,code,em,li,mark,ol,span,strong,ul,dl,dt,dd',
        'group' => 'text',
        'id' => 'attr',
        'label' => 'text-html:a,code',
        'labels' => 'array-string',
        'name' => 'attr',
        'options' => 'array-consolidate',
        'original_name' => 'attr',
        'original_type' => 'attr',
        'type' => 'attr',
        'validation' => 'text',
    ];

    protected function defaults(): array
    {
        return [
            'after' => '',
            'checked' => false,
            'class' => '',
            'conditions' => 'always',
            'description' => '',
            'group' => '',
            'id' => '',
            'label' => '',
            'labels' => [],
            'multiple' => false,
            'name' => '',
            'options' => [],
            'required' => false,
            'selected' => false,
            'text' => '', // this value could be a HTML string
            'type' => '',
            'value' => '', // this value could be either an array or string
            'validation' => '',
        ];
    }
}
