<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Helpers\Cast;

class CustomValidator extends AbstractValidator
{
    public function isValid(): bool
    {
        return Cast::toBool(glsr()->filter('validate/custom', true, $this->request));
    }

    public function performValidation(): void
    {
        // true or the error as a string
        $validated = glsr()->filter('validate/custom', true, $this->request);
        if (true === Cast::toBool($validated)) {
            return;
        }
        if (!is_string($validated)) {
            $validated = __('The review submission failed. Please notify the site administrator.', 'site-reviews');
        }
        $this->fail($validated);
    }
}
