<?php

namespace GeminiLabs\SiteReviews\Modules\Html\FieldElements;

use GeminiLabs\SiteReviews\Arguments;
use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Html\FieldElements\Concerns\BuildsTextControl;
use GeminiLabs\SiteReviews\Modules\Html\SettingField;

class Textarea extends AbstractFieldElement
{
    use BuildsTextControl;

    public const MAX_LENGTH = Limits::FIELD_TEXTAREA;

    public function defaults(): array
    {
        $locations = [
            'setting' => 'large-text',
            'widget' => 'widefat',
        ];
        return array_filter([
            'class' => $locations[$this->field->location()] ?? '',
        ]);
    }

    public function required(): array
    {
        $field = $this->field;
        $autosize = $field instanceof SettingField && $field->autosize;
        $locations = [
            'setting' => $autosize ? 'glsr-setting-field__autosize' : '',
        ];
        $styles = [
            'setting' => $autosize ? $this->autosizeStyle() : '',
        ];
        return [
            'class' => $locations[$this->field->location()] ?? '',
            'style' => $styles[$this->field->location()] ?? '',
        ];
    }

    protected function autosizeStyle(): string
    {
        // CSS field-sizing ignores the rows attribute
        $rows = max(2, (int) $this->field->rows);
        return "min-height:{$rows}lh";
    }

    protected function controlClass(Arguments $args): string
    {
        if ($this->isSingleLine($args)) {
            return 'glsr-text-control glsr-text-control--single-line';
        }
        return 'glsr-text-control';
    }

    protected function controlField(Arguments $args): string
    {
        $rows = $this->isSingleLine($args) ? ['rows' => 1] : [];
        return $this->field->builder()->textarea(wp_parse_args($rows, $args->toArray()));
    }

    protected function isSingleLine(Arguments $args): bool
    {
        return 'text' === $args->sanitizer; // saved as one line
    }
}
