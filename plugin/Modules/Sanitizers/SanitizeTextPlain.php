<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

class SanitizeTextPlain extends SanitizeTextHtml
{
    public function allowedHtml(): array
    {
        return [];
    }

    public function run(): string
    {
        if ('multiline' === $this->args[0]) {
            return sanitize_textarea_field(parent::run());
        }
        return sanitize_text_field(parent::run());
    }
}
