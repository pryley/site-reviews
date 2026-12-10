<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Contracts\FormContract;
use GeminiLabs\SiteReviews\Contracts\ValidatorContract;
use GeminiLabs\SiteReviews\Request;

abstract class AbstractValidator implements ValidatorContract
{
    protected array $errors = [];
    protected ?FormContract $form;
    protected Request $request;

    /**
     * @param FormContract|null $form the form the request was submitted from, none for a review created in code
     */
    public function __construct(Request $request, ?FormContract $form = null)
    {
        $this->form = $form;
        $this->request = $request;
    }

    public function alreadyFailed(): bool
    {
        return glsr()->session()->cast('form_invalid', 'bool');
    }

    public function fail(string $message, ?string $loggedMessage = null): void
    {
        glsr()->sessionSet('form_errors', $this->errors);
        glsr()->sessionSet('form_invalid', true);
        glsr()->sessionSet('form_message', $message);
        glsr()->sessionSet('form_values', $this->request->toArray());
        if (!empty($loggedMessage)) {
            glsr_log()->info($loggedMessage)->debug($this->request->toArray());
        }
    }

    public function request(): Request
    {
        return $this->request;
    }

    /**
     * @return static
     */
    public function validate()
    {
        if (!$this->alreadyFailed()) {
            $this->performValidation();
        }
        return $this;
    }
}
