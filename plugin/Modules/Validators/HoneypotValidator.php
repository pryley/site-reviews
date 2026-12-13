<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Modules\Honeypot;

class HoneypotValidator extends AbstractValidator
{
    /**
     * The message for a submission the honeypot caught.
     */
    protected function invalidMessage(): string
    {
        return __('This review has been flagged as possible spam and cannot be submitted.', 'site-reviews');
    }

    protected function performValidation(): void
    {
        $hash = glsr(Honeypot::class)->hash($this->request->form_id);
        $isValid = isset($this->request[$hash]) && empty($this->request[$hash]);
        if (glsr()->filterBool('validate/honeypot', $isValid, $this->request)) {
            $this->pass();
            return;
        }
        $this->fail($this->invalidMessage(), 'The Honeypot caught a bad submission.');
    }
}
