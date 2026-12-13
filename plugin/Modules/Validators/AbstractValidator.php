<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Contracts\FormContract;
use GeminiLabs\SiteReviews\Contracts\ValidatorContract;
use GeminiLabs\SiteReviews\Request;

abstract class AbstractValidator implements ValidatorContract
{
    protected array $errors = [];
    protected ?FormContract $form;
    protected string $message = '';
    protected Request $request;
    protected bool $valid = false;

    /**
     * @param FormContract|null $form the form the request was submitted from, none for a review created in code
     */
    public function __construct(Request $request, ?FormContract $form = null)
    {
        $this->form = $form;
        $this->request = $request;
    }

    /**
     * @return array<string, string[]>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function message(): string
    {
        return $this->message;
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
        $this->performValidation();
        return $this;
    }

    protected function fail(string $message, ?string $loggedMessage = null): void
    {
        $this->message = $message;
        $this->valid = false;
        if (!empty($loggedMessage)) {
            glsr_log()->info($loggedMessage)->debug($this->request->toArray());
        }
    }

    protected function pass(): void
    {
        $this->message = '';
        $this->valid = true;
    }

    abstract protected function performValidation(): void;
}
