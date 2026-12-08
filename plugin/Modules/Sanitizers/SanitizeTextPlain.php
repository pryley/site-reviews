<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Text;

/**
 * Encoded text with no tags, can be single or multiline.
 * Returns unslashed data.
 */
class SanitizeTextPlain extends SanitizeTextHtml
{
    public function allowedHtml(): array
    {
        return [];
    }

    public function run(): string
    {
        $text = $this->html([]);
        if ('multiline' !== $this->args[0]) {
            return Text::singleline($text);
        }
        return Text::multiline($text);
    }
}
