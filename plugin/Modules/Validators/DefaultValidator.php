<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Defaults\ValidateReviewDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Modules\Html\ReviewForm;
use GeminiLabs\SiteReviews\Modules\ValidationRules;
use GeminiLabs\SiteReviews\Request;

class DefaultValidator extends AbstractValidator
{
    public function request(): Request
    {
        $values = glsr(ValidateReviewDefaults::class)->merge($this->request->toArray());
        return new Request($values);
    }

    public function rules(): array
    {
        $form = $this->form ?? new ReviewForm([], $this->request->toArray());
        $rules = $form->validationRules();
        // exclude fields omitted with the hide option
        $excluded = Arr::convertFromString($this->request->cast('excluded', 'string'));
        $rules = array_diff_key($rules, array_flip($excluded));
        return glsr()->filterArray('validation/rules', $rules, $this->request);
    }

    protected function performValidation(): void
    {
        $this->errors = glsr(ValidationRules::class)->validate(
            $this->request->toArray(),
            $this->rules(),
        );
        if (empty($this->errors)) {
            $this->pass();
            return;
        }
        $this->fail(__('Please fix the form errors.', 'site-reviews'));
    }
}
