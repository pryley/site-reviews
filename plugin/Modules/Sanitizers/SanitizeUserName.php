<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Limits;

/**
 * A reviewer's name with the email domain and special characters removed.
 */
class SanitizeUserName extends AbstractStringSanitizer
{
    public const MAX_LENGTH = Limits::SANITIZER_USER_NAME;

    public array $args;
    public $value;
    public array $values;

    public function __construct($value, array $args = [], array $values = [])
    {
        $this->args = array_pad($args, 2, ''); // minimum of 2 args
        $this->value = $this->userValue($value);
        $this->values = $values;
    }

    public function run(): string
    {
        $value = $this->sanitizeValue($this->value()); // allow any valid name value
        if (defined('WP_IMPORTING')) {
            return $value;
        }
        if ('' !== $value) { // allow "0"
            return $value;
        }
        $fallback = Cast::toString($this->args[0]); // try the fallback value
        if ('current_user' === $fallback) {
            $fallback = $this->userValue(wp_get_current_user());
        }
        return $this->sanitizeValue($fallback);
    }

    protected function sanitizeValue(string $value): string
    {
        $name = (new SanitizeText($value))->run(); // remove tags and line breaks
        $name = explode('@', ltrim($name, '@ '))[0]; // prevent exposing user email
        $name = str_replace(['"', '<', '=', '>', '[', '\\', ']', '`', '{', '}'], ' ', $name);
        $name = sanitize_text_field($name); // percent-encoded octets and extra spaces
        return htmlspecialchars($name, \ENT_NOQUOTES, 'UTF-8'); // only & is left to encode
    }

    /**
     * @param mixed $user
     */
    protected function userValue($user): string
    {
        if (!is_object($user)) {
            return Cast::toString($user);
        }
        if ($user instanceof \WP_User && !$user->exists()) {
            return '';
        }
        $displayName = $user->display_name ?? '';
        $userNicename = $user->user_nicename ?? '';
        $userLogin = $user->user_login ?? '';
        return $displayName ?: $userNicename ?: $userLogin;
    }
}
