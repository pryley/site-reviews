<?php

namespace GeminiLabs\SiteReviews\Contracts;

interface MigrateContract
{
    public function run(): bool;
}
