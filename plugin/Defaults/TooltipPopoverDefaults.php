<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Modules\Sanitizer;

class TooltipPopoverDefaults extends AbstractDefaults
{
    public array $casts = [
        'inline' => 'bool',
        'placement' => 'string',
        'syntax' => 'string',
    ];

    public array $enums = [
        'placement' => ['bottom', 'top', 'top-start'],
        'syntax' => ['bash', 'css', 'html', 'js', 'php', 'shortcode'],
    ];

    protected function defaults(): array
    {
        return [
            'class' => '',
            'inline' => false, // if the popover is printed inside a paragraph
            'placement' => 'top',
            'syntax' => '', // the language of a popover that shows code
        ];
    }

    protected function finalize(array $values = []): array
    {
        $syntax = !empty($values['syntax']) ? 'glsr-tooltip--code' : '';
        $values['inline'] = $values['inline'] && empty($values['syntax']); // code is a block
        $placement = match ($values['placement']) {
            'bottom' => 'glsr-tooltip--below',
            'top-start' => 'glsr-tooltip--start',
            default => '',
        };
        $values['class'] = glsr(Sanitizer::class)->sanitizeAttrClass(
            "glsr-tooltip {$values['class']} {$syntax} {$placement}"
        );
        return $values;
    }
}
