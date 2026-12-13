<?php

namespace GeminiLabs\SiteReviews\Contracts;

use GeminiLabs\SiteReviews\Request;

interface ValidatorContract
{
    /**
     * @return array<string, string[]>
     */
    public function errors(): array;

    public function isValid(): bool;

    public function message(): string;

    public function request(): Request;

    /**
     * @return static
     */
    public function validate();
}
