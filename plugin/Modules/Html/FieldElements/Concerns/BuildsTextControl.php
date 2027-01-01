<?php

namespace GeminiLabs\SiteReviews\Modules\Html\FieldElements\Concerns;

use GeminiLabs\SiteReviews\Arguments;
use GeminiLabs\SiteReviews\Modules\Html\Tooltip;

/**
 * Builds a text or textarea setting with its tag select, test email button and reset button.
 */
trait BuildsTextControl
{
    protected function buildSettingField(Arguments $args): string
    {
        if (!$this->hasTextControls($args)) {
            return $this->field->builder()->build($this->tag(), $args->toArray());
        }
        return $this->field->builder()->div([
            'class' => $this->controlClass($args),
            'text' => $this->controlField($args).$this->toolbar($args),
        ]);
    }

    protected function controlClass(Arguments $args): string
    {
        return 'glsr-text-control';
    }

    protected function controlField(Arguments $args): string
    {
        return $this->field->builder()->build($this->tag(), $args->toArray());
    }

    protected function hasTextControls(Arguments $args): bool
    {
        return !empty($args->default) || !empty($args->tags);
    }

    protected function resetButton(Arguments $args): string
    {
        if (empty($args->default)) {
            return '';
        }
        $tooltipId = "{$this->field->id}-reset-tooltip";
        $button = $this->field->builder()->button([
            'aria-label' => esc_attr_x('Reset value to default', 'admin-text', 'site-reviews'),
            'class' => 'button glsr-text-control__reset dashicons dashicons-undo hide-if-no-js',
            'data-default' => esc_attr($args->default),
            'data-tooltip' => $tooltipId,
            'type' => 'button',
        ]);
        return $button.glsr(Tooltip::class)->tooltip($tooltipId, _x('Reset value to default', 'admin-text', 'site-reviews'));
    }

    protected function tagInserter(Arguments $args): string
    {
        if (empty($args->tags)) {
            return '';
        }
        $tags = array_keys($args->tags);
        $options = array_combine($tags, $tags);
        return $this->field->builder()->select([
            'aria-label' => esc_attr_x('Insert a tag', 'admin-text', 'site-reviews'),
            'class' => 'hide-if-no-js',
            'options' => ['' => _x('Insert a tag', 'admin-text', 'site-reviews')] + $options,
        ]);
    }

    protected function testButton(Arguments $args): string
    {
        if (empty($args->test_email)) {
            return '';
        }
        $tooltipId = "{$this->field->id}-test-tooltip";
        $button = $this->field->builder()->button([
            'aria-label' => esc_attr_x('Send a test email', 'admin-text', 'site-reviews'),
            'class' => 'button glsr-text-control__test dashicons dashicons-email hide-if-no-js',
            'data-email' => esc_attr($args->test_email),
            'data-tooltip' => $tooltipId,
            'type' => 'button',
        ]);
        return $button.glsr(Tooltip::class)->tooltip($tooltipId, _x('Send a test email', 'admin-text', 'site-reviews'));
    }

    protected function toolbar(Arguments $args): string
    {
        if (empty($args->tags)) {
            return $this->resetButton($args);
        }
        return $this->field->builder()->div([
            'class' => 'glsr-text-control__toolbar',
            'text' => $this->tagInserter($args).$this->testButton($args).$this->resetButton($args),
        ]);
    }
}
