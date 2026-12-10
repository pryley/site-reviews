<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Contracts\FieldContract;
use GeminiLabs\SiteReviews\Defaults\CustomFieldsDefaults;
use GeminiLabs\SiteReviews\Defaults\ValidationStringsDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Modules\Html\FieldElements\Textarea;

/**
 * Checks that submitted values are not longer than their fields allow.
 */
class LengthValidator extends AbstractValidator
{
    /**
     * @return array<string, string[]>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function isValid(): bool
    {
        $this->errors = [];
        if (null === $this->form) {
            return true; // no limit for a review created in code
        }
        $values = $this->request->toArray();
        $stored = $this->form->storedValues();
        $names = [];
        foreach ($this->form->fields() as $field) {
            $name = (string) $field->original_name;
            $names[] = $name;
            $limit = $field->maxLength();
            if ($limit < 1 || !array_key_exists($name, $values)) {
                continue;
            }
            $error = $this->error($values[$name], $field, $limit, $stored[$name] ?? null);
            if ('' !== $error) {
                $this->errors[$name] = [$error];
            }
        }
        $strings = glsr(ValidationStringsDefaults::class)->defaults();
        foreach ($this->valuesWithoutField($values, $names) as $name => $value) {
            if ($this->isTooLong($value, Textarea::MAX_LENGTH, $stored[$name] ?? null)) {
                $this->errors[$name] = [$strings['toolong']];
            }
        }
        return empty($this->errors);
    }

    public function performValidation(): void
    {
        if (!$this->isValid()) {
            $this->fail(__('Please fix the form errors.', 'site-reviews'));
        }
    }

    /**
     * The error for a value over the limit of its field.
     *
     * @param mixed $value
     * @param mixed $stored the value already saved for the field, null when there is none
     */
    protected function error($value, FieldContract $field, int $limit, $stored): string
    {
        $strings = glsr(ValidationStringsDefaults::class)->defaults();
        $tooLong = $limit < $field->fieldElement()->maxLength()
            ? sprintf($strings['maxlength'], $limit)
            : $strings['toolong'];
        if (!is_array($value)) {
            return !is_scalar($value) || $this->isTooLong((string) $value, $limit, $stored) ? $tooLong : '';
        }
        if (!$field->isMultiField()) {
            return $tooLong; // a list where one value is expected
        }
        $options = count(Arr::consolidate($field->options));
        if ($options > 0 && count($value) > $options) {
            return sprintf($strings['max'], $options);
        }
        foreach ($value as $item) {
            if (!is_scalar($item) || $this->isTooLong((string) $item, $limit, null)) {
                return $tooLong;
            }
        }
        return '';
    }

    /**
     * If the value is over the limit and longer than the value already saved.
     *
     * @param mixed $stored
     */
    protected function isTooLong(string $value, int $limit, $stored): bool
    {
        if ($this->length($value) <= $limit) {
            return false;
        }
        if (null === $stored) {
            return true;
        }
        $stored = Cast::toString($stored);
        return $value !== $stored && $this->length($value) > $this->length($stored);
    }

    protected function length(string $value): int
    {
        return mb_strlen(str_replace("\r\n", "\n", $value)); // count a line break as one character
    }

    /**
     * The submitted values that have no field in the form.
     *
     * @param string[] $names the field names of the form
     *
     * @return array<string, string>
     */
    protected function valuesWithoutField(array $values, array $names): array
    {
        $withoutField = [];
        if (array_key_exists('response', $values) && !in_array('response', $names, true)) {
            $withoutField['response'] = Cast::toString($values['response']);
        }
        foreach (array_keys(glsr(CustomFieldsDefaults::class)->merge($values)) as $key) {
            if (array_key_exists($key, $values) && !in_array($key, $names, true)) {
                $withoutField[$key] = Cast::toString($values[$key]); // a flat list is joined, as the key stores it
            }
        }
        return $withoutField;
    }
}
