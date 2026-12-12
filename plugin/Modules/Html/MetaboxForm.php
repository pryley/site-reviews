<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Contracts\FieldContract;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Review;

class MetaboxForm extends Form
{
    public bool $editable;
    public Review $review;

    public function __construct(Review $review, array $args = [])
    {
        // disable the fields until Edit Details is ticked
        $this->editable = Cast::toBool($args['editable'] ?? 'add' === glsr_current_screen()->action);
        $this->review = $review;
        parent::__construct($args, array_merge(
            $review->toArray(),
            $review->custom()->toArray(),
        ));
    }

    /**
     * The HTML of the fields without the form element.
     */
    public function build(): string
    {
        return $this->buildFields();
    }

    public function config(): array
    {
        $config = glsr()->config('forms/metabox-fields');
        if (count(glsr()->retrieveAs('array', 'review_types')) < 2) {
            unset($config['type']);
        }
        if (in_array($this->review->type, ['', 'local'])) {
            unset($config['url']);
        }
        foreach ($config as $key => $values) {
            $value = $this->session->values[$key] ?? '';
            if (is_array($value)) {
                $value = wp_json_encode($value);
            }
            $config[$key] = wp_parse_args($values, [
                'data-value' => esc_attr($value),
            ]);
        }
        return $config;
    }

    public function fieldClass(): string
    {
        return MetaboxField::class;
    }

    protected function buildFields(): string
    {
        $fields = [];
        foreach ($this->hidden() as $field) {
            $fields[] = $field->build();
        }
        foreach ($this->visible() as $field) {
            $fields[] = $field->build();
        }
        $rendered = implode("\n", $fields);
        return $rendered;
    }

    /**
     * Normalize the field with the form's session data.
     */
    protected function normalizeField(FieldContract $field): void
    {
        $this->normalizeFieldChecked($field);
        $this->normalizeFieldDisabled($field);
        $this->normalizeFieldValue($field);
    }

    protected function normalizeFieldDisabled(FieldContract $field): void
    {
        $field->disabled = !$this->editable;
    }

    /**
     * Decode the stored value of a field.
     */
    protected function normalizeFieldValue(FieldContract $field): void
    {
        parent::normalizeFieldValue($field);
        if (is_string($field->value)) {
            $field->value = Text::decode($field->value);
        } elseif (is_array($field->value)) {
            $field->value = array_map(fn ($item) => is_string($item) ? Text::decode($item) : $item, $field->value);
        }
    }

    protected function signForm(): void
    {
        // the metabox form isn't signed
    }
}
