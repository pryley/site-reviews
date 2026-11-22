<?php

namespace GeminiLabs\SiteReviews\Modules\Validator;

use GeminiLabs\SiteReviews\Contracts\FieldContract;
use GeminiLabs\SiteReviews\Defaults\ValidationStringsDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;

/**
 * The length of each value a form was submitted with, by the type of its field.
 */
class LengthValidator extends ValidatorAbstract
{
    public function isValid(): bool
    {
        $this->errors = [];
        if (null === $this->form) {
            return true; // a review created in code has no limit
        }
        $values = $this->request->toArray();
        foreach ($this->form->fields() as $field) {
            $name = (string) $field->original_name;
            $limit = $field->maxLength();
            if ($limit < 1 || !array_key_exists($name, $values)) {
                continue;
            }
            $error = $this->error($values[$name], $field, $limit);
            if ('' !== $error) {
                $this->errors[$name] = [$error];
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
     * The error for a value over the limit of its field, or an empty string.
     *
     * @param mixed $value
     */
    protected function error($value, FieldContract $field, int $limit): string
    {
        $strings = glsr(ValidationStringsDefaults::class)->defaults();
        $tooLong = sprintf($strings['maxlength'], $limit);
        if (!is_array($value)) {
            return !is_scalar($value) || $this->length((string) $value) > $limit ? $tooLong : '';
        }
        if (!$field->isMultiField()) {
            return $tooLong; // a list where one value is expected
        }
        $options = count(Arr::consolidate($field->options));
        if ($options > 0 && count($value) > $options) {
            return sprintf($strings['max'], $options);
        }
        foreach ($value as $item) {
            if (!is_scalar($item) || $this->length((string) $item) > $limit) {
                return $tooLong;
            }
        }
        return '';
    }

    protected function length(string $value): int
    {
        return mb_strlen(str_replace("\r\n", "\n", $value)); // a line break is one character, as the browser counts it
    }
}
