<?php

namespace GeminiLabs\SiteReviews\Contracts;

use GeminiLabs\SiteReviews\Request;

interface CommandContract
{
    public function fail(): void;

    public function failed(): bool;

    public function handle(): void;

    public function hasRequest(): bool;

    public function pass(): void;

    public function referer(): string;

    public function request(): Request;

    public function response(): array;

    public function sendJsonResponse(): void;

    public function successful(): bool;
}
