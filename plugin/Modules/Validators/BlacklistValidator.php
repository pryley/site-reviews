<?php

namespace GeminiLabs\SiteReviews\Modules\Validators;

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Limits;

class BlacklistValidator extends AbstractValidator
{
    protected bool $blacklisted = false;

    /**
     * If the review matched the blacklist and was not rejected.
     */
    public function isBlacklisted(): bool
    {
        return $this->blacklisted;
    }

    /**
     * The blacklisted entries.
     */
    protected function blacklist(): string
    {
        return 'comments' === glsr_get_option('forms.blacklist.integration')
            ? trim(glsr(OptionManager::class)->wp('disallowed_keys', '', 'string'))
            : trim(glsr_get_option('forms.blacklist.entries', '', 'string'));
    }

    protected function performValidation(): void
    {
        $target = implode("\n", array_filter([
            $this->request->name,
            $this->request->content,
            $this->request->email,
            $this->request->ip_address,
            $this->request->title,
        ]));
        $isValid = $this->validateBlacklist($target);
        if (glsr()->filterBool('validate/blacklist', $isValid, $target, $this->request)) {
            $this->pass();
            return;
        }
        if ('reject' !== glsr_get_option('forms.blacklist.action')) {
            $this->blacklisted = true;
            $this->pass();
            return;
        }
        $this->fail(
            __('Your review cannot be submitted at this time.', 'site-reviews'),
            'Blacklisted submission detected.'
        );
    }

    protected function validateBlacklist(string $target): bool
    {
        if (empty($blacklist = $this->blacklist())) {
            return true;
        }
        $lines = explode("\n", $blacklist);
        foreach ((array) $lines as $line) {
            $line = trim($line);
            if (empty($line) || Limits::VALIDATOR_BLACKLIST < mb_strlen($line, 'UTF-8')) {
                continue;
            }
            $pattern = sprintf('#%s#iu', preg_quote($line, '#'));
            if (preg_match($pattern, $target)) {
                return false;
            }
        }
        return true;
    }
}
