<?php

namespace GeminiLabs\SiteReviews\Contracts;

use GeminiLabs\SiteReviews\Request;

interface ValidatorContract
{
    public function fail(string $message, ?string $loggedMessage = null): void;

    public function failed(): bool;

    public function isValid(): bool;

    public function request(): Request;

    public function performValidation(): void;

    /**
     * @return static
     */
    public function validate();
}
