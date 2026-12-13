<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

class PermissionValidator extends AbstractValidator
{
    protected function performValidation(): void
    {
        if (!glsr_get_option('general.require.login', false, 'bool') || is_user_logged_in()) {
            $this->pass();
            return;
        }
        $this->fail(__('You must be logged in to submit a review.', 'site-reviews'));
    }
}
