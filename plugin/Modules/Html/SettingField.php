<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Contracts\BuilderContract;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Modules\Sanitizer;

/**
 * @property bool   $autosize
 * @property mixed  $default
 * @property array  $depends_on
 * @property bool   $is_hidden
 * @property array  $tags
 * @property string $test_email the email that the Send a test email button sends
 * @property string $tooltip
 */
class SettingField extends Field
{
    public function __construct(array $args = [])
    {
        $field = wp_parse_args($args, [
            'autosize' => false,
            'default' => '',
            'depends_on' => [],
            'tags' => [],
            'test_email' => '',
            'tooltip' => '',
        ]);
        parent::__construct($field);
    }

    public function builder(): BuilderContract
    {
        return glsr(SettingBuilder::class);
    }

    public function buildField(): string
    {
        $data = [
            'context' => [
                'class' => $this->classAttrField(),
                'depends_on' => esc_attr($this->offsetGet('data-depends') ?? ''),
                'field' => $this->buildFieldElement(),
                'label' => $this->buildFieldLabel(),
                'legend' => esc_html($this->label),
            ],
            'field' => $this,
        ];
        return $this->isChoiceField()
            ? glsr(Template::class)->build('partials/form/table-row-multiple', $data)
            : glsr(Template::class)->build('partials/form/table-row', $data);
    }

    public function buildFieldAfter(): string
    {
        if (empty($this->after)) {
            return '';
        }
        return "&nbsp;{$this->after}";
    }

    public function buildFieldDescription(): string
    {
        if (empty($this->description)) {
            return '';
        }
        return $this->builder()->p([
            'class' => 'description',
            'text' => $this->description,
        ]);
    }

    public function buildFieldElement(): string
    {
        $element = $this->fieldElement()->build([
            'label' => '', // don't build the field label here
        ]);
        $after = $this->buildFieldAfter();
        $description = $this->buildFieldDescription();
        return $element.$after.$description;
    }

    public function buildFieldLabel(): string
    {
        $label = $this->builder()->label([
            'for' => !$this->isChoiceField() ? $this->id : '',
            'text' => $this->label,
        ]);
        return $this->builder()->div([
            'text' => $this->buildFieldTooltip().$label,
        ]);
    }

    public function buildFieldTooltip(): string
    {
        if (empty($this->tooltip)) {
            return '';
        }
        return glsr(Tooltip::class)->help("{$this->id}-help", $this->label, $this->tooltip, [
            'placement' => 'top-start',
        ]);
    }

    public function location(): string
    {
        return 'setting';
    }

    public function namePrefix(): string
    {
        return glsr(OptionManager::class)->optionKey();
    }

    protected function classAttrField(): string
    {
        $classes = ['glsr-setting-field'];
        if ($this->is_hidden) {
            $classes[] = 'hidden';
        }
        $classes = implode(' ', $classes);
        return glsr(Sanitizer::class)->sanitizeAttrClass($classes);
    }
}
