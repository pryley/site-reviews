<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Modules\Sanitizer;

class TooltipButtonDefaults extends AbstractDefaults
{
    public array $casts = [
        'hover' => 'bool',
    ];

    protected function defaults(): array
    {
        return [
            'class' => '',
            'hover' => false, // if hover and focus open the popover
            'icon' => 'dashicons-editor-help',
        ];
    }

    protected function finalize(array $values = []): array
    {
        $help = $values['hover'] ? 'glsr-help' : '';
        $values['class'] = glsr(Sanitizer::class)->sanitizeAttrClass(
            "glsr-tooltip__button {$help} dashicons-before {$values['icon']} {$values['class']}"
        );
        return $values;
    }
}
