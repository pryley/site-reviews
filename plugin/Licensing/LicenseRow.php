<?php

namespace GeminiLabs\SiteReviews\Licensing;

use GeminiLabs\SiteReviews\Modules\Html\SettingField;

/**
 * The "License Key" row at the top of Settings > General.
 */
class LicenseRow
{
    public const ADDON_ID = 'site-reviews-premium';
    public const PLUGIN_FILE = 'site-reviews-premium/site-reviews-premium.php';

    public const STATE_INACTIVE = 1; // no key or an invalid saved key
    public const STATE_ACTIVE = 2; // a valid key without premium on disk
    public const STATE_ON_DISK = 3; // a valid key with premium on disk but inactive
    public const STATE_INSTALLED = 4; // a valid key with premium registered

    protected ?Check $check = null;
    protected string $checkedKey = '';

    /**
     * The Plugins screen's activation link.
     */
    public function activateUrl(): string
    {
        $url = add_query_arg([
            'action' => 'activate',
            'plugin' => static::PLUGIN_FILE,
        ], self_admin_url('plugins.php'));
        return wp_nonce_url($url, 'activate-plugin_'.static::PLUGIN_FILE);
    }

    /**
     * The names of the addons replaced by premium.
     */
    public function addonNames(): array
    {
        $names = [];
        foreach (array_keys(glsr()->retrieveAs('array', 'licensed', [])) as $addonId) {
            if (static::ADDON_ID !== $addonId && null !== glsr()->addon($addonId)) {
                $names[] = glsr($addonId)->name;
            }
        }
        natcasesort($names);
        return array_values($names);
    }

    public function canInstall(): bool
    {
        foreach (['install_plugins', 'activate_plugins', 'manage_options'] as $capability) {
            if (!current_user_can($capability)) {
                return false;
            }
        }
        return wp_is_file_mod_allowed('site_reviews_premium_install');
    }

    public function check(bool $force = false): ?Check
    {
        $key = $this->savedKey();
        if ('' === $key) {
            return null;
        }
        if ($force || $this->isStale($key)) {
            $this->check = glsr(LicenseServer::class)->check(static::ADDON_ID, $key, $force); // the row reads it several times
            $this->checkedKey = $key;
        }
        return $this->check;
    }

    public function flush(): void
    {
        $this->check = null;
        glsr(LicenseServer::class)->flush(static::ADDON_ID);
        glsr(License::class)->reset();
    }

    public function isActive(): bool
    {
        return (bool) $this->check()?->isValid();
    }

    public function isInstalled(): bool
    {
        return !is_null(glsr()->addon(static::ADDON_ID));
    }

    public function isOnDisk(): bool
    {
        return file_exists(\WP_PLUGIN_DIR.'/'.static::PLUGIN_FILE);
    }

    public function key(): string
    {
        $saved = $this->savedKey();
        return '' !== $saved ? $saved : glsr(License::class)->premiumKey();
    }

    /**
     * The License Key field.
     * Readonly while the key is active so the settings form submits it.
     */
    public function keyField(): SettingField
    {
        $args = [
            'class' => 'regular-text',
            'id' => 'glsr-premium-license-key',
            'label' => _x('License Key', 'admin-text', 'site-reviews'),
            'name' => 'settings.licenses.'.static::ADDON_ID,
            'placeholder' => _x('Paste license key', 'admin-text', 'site-reviews'),
            /* translators: %s: link to the License Keys page */
            'tooltip' => sprintf(_x('Enter the license key here. Your license can be found on the %s page of your account.', 'link to License Keys page (admin-text)', 'site-reviews'),
                glsr_premium_link('license-keys')
            ),
            'type' => 'secret',
            'value' => $this->key(),
        ];
        if ($this->isActive()) {
            $args['readonly'] = true;
        }
        return new SettingField($args);
    }

    /**
     * The text under the field.
     *
     * @return array{text: string, type: string}
     */
    public function message(): array
    {
        $check = $this->check();
        if (null === $check) {
            return $this->isInstalled() || '' !== $this->key()
                ? $this->text('') // the section notice says it
                : $this->text(_x('Already purchased? Enter your license key to enable Site Reviews Premium.', 'admin-text', 'site-reviews'), 'description');
        }
        if ($check->isValid() && $check->expiresSoon()) {
            /* translators: %s: the expiry date */
            $text = sprintf(_x('Your license key expires soon! It expires on %s.', 'admin-text', 'site-reviews'), $this->date($check->expires));
            return $this->text(trim($text.' '.$this->subscriptionMessage($check->subscription)), 'warning');
        }
        return $this->messageFor($check);
    }

    /**
     * The notice above the row.
     *
     * @return array{text: string, type: string}
     */
    public function notice(): array
    {
        $addons = $this->addonNames();
        $names = wp_sprintf_l('%l', $addons);
        $replaces = empty($addons) ? '' : sprintf(
            /* translators: %s: the names of the active addons */
            _nx('It replaces %s with one plugin and imports its settings.', 'It replaces %s with one plugin and imports their settings.', count($addons), 'admin-text', 'site-reviews'),
            $names
        );
        $sentence = fn (string $first, string $second = '') => trim($first.' '.$second);
        $link = fn (string $text) => sprintf('<a href="%s">%s</a>', esc_url(glsr_admin_url('premium')), $text);
        $notices = [
            'installed' => fn () => $this->text(''),
            'on-disk' => fn () => $this->text($sentence(_x('Site Reviews Premium is installed but not active. Activate it to unlock all features.', 'admin-text', 'site-reviews'), $replaces), 'info'),
            'install' => fn () => $this->text($sentence(_x('Your license is active. Install Site Reviews Premium to unlock all features.', 'admin-text', 'site-reviews'), $replaces), 'info'),
            'download' => fn () => $this->text($sentence(sprintf(
                /* translators: %s: link to the account page */
                _x('Your license is active. Download Site Reviews Premium from %s and upload it on the Plugins screen.', 'admin-text', 'site-reviews'),
                glsr_premium_link('account', _x('your account', 'admin-text', 'site-reviews'))
            ), $replaces), 'info'),
            'unreachable' => fn () => $this->text(''), // the message under the field says so
            'unlicensed' => fn () => $this->text(_x('Site Reviews Premium is not receiving updates because it has no valid license key. Verify your license key to receive updates again.', 'admin-text', 'site-reviews'), 'warning'),
            'refused' => fn () => $this->text($sentence(
                _x('Site Reviews Premium cannot be installed until a valid license key is verified.', 'admin-text', 'site-reviews'),
                /* translators: %s: the names of the active addons */
                empty($addons) ? '' : sprintf(_x('You are using %s, which it replaces.', 'admin-text', 'site-reviews'), $names)
            ), 'warning'),
            'flagged' => fn () => $this->text(_x('Your license includes Site Reviews Premium. Verify your license key to install it.', 'admin-text', 'site-reviews'), 'info'),
            'flagged-addons' => fn () => $this->text(sprintf(
                /* translators: %s: the names of the active addons */
                _nx('You are using %s, and your license includes Site Reviews Premium, which replaces it. Verify your license key to install it.', 'You are using %s, and your license includes Site Reviews Premium, which replaces them with one plugin. Verify your license key to install it.', count($addons), 'admin-text', 'site-reviews'),
                $names
            ), 'info'),
            'upsell-addons' => fn () => $this->text(sprintf(
                /* translators: %1$s: the names of the active addons, %2$s: link with the text "Site Reviews Premium" */
                _nx('You are using %1$s. Site Reviews Premium replaces it and adds more features: consider upgrading to %2$s.', 'You are using %1$s. Site Reviews Premium replaces them with one plugin and adds more features: consider upgrading to %2$s.', count($addons), 'admin-text', 'site-reviews'),
                $names,
                $link(_x('Site Reviews Premium', 'admin-text', 'site-reviews'))
            ), 'info'),
            'upsell' => fn () => $this->text(sprintf(
                /* translators: %s: link with the text "Upgrade to Site Reviews Premium" */
                _x('You are using the free Site Reviews plugin. It doesn\'t need a license key. Want custom forms, customer photos, carousels and more? %s', 'admin-text', 'site-reviews'),
                $link(_x('Upgrade to Site Reviews Premium', 'admin-text', 'site-reviews'))
            ), 'info'),
        ];
        return $notices[$this->noticeCase($addons)]();
    }

    public function render(): string
    {
        $field = $this->keyField();
        $check = $this->check();
        return glsr()->build('partials/settings/premium-license', [
            'activate_url' => $this->activateUrl(),
            'can_delete' => '' !== $this->savedKey() && (null === $check || $check->isReachable()),
            'can_install' => $this->canInstall(),
            'field' => $field->buildFieldElement(),
            'label' => $field->buildFieldLabel(),
            'message' => $this->message(),
            'notice' => $this->notice(),
            'state' => $this->state(),
        ]);
    }

    public function savedKey(): string
    {
        return glsr_get_option('licenses.'.static::ADDON_ID, '', 'string');
    }

    public function state(): int
    {
        if (!$this->isActive()) {
            return static::STATE_INACTIVE;
        }
        if ($this->isInstalled()) {
            return static::STATE_INSTALLED;
        }
        if ($this->isOnDisk()) {
            return static::STATE_ON_DISK;
        }
        return static::STATE_ACTIVE;
    }

    protected function date(string $date): string
    {
        return date_i18n(get_option('date_format'), strtotime($date));
    }

    protected function expiryMessage(Check $check): string
    {
        if ($check->lifetime) {
            return _x('License key never expires.', 'admin-text', 'site-reviews');
        }
        /* translators: %s: the expiry date */
        return sprintf(_x('Your license key expires on %s.', 'admin-text', 'site-reviews'), $this->date($check->expires));
    }

    protected function isStale(string $key): bool
    {
        return null === $this->check || $key !== $this->checkedKey;
    }

    /**
     * The text under the field for the check's verdict.
     *
     * @return array{text: string, type: string}
     */
    protected function messageFor(Check $check): array
    {
        $subscription = $this->subscriptionMessage($check->subscription);
        return match ($check->verdict) {
            Verdict::Unreachable => $this->text(_x('The license server could not be reached. Please try again later.', 'admin-text', 'site-reviews'), 'warning'),
            Verdict::Expired => $this->text(sprintf(
                /* translators: %1$s: the expiry date, %2$s: the renewal link's opening tag, %3$s: its closing tag */
                _x('Your license key expired on %1$s. Please %2$srenew it%3$s.', 'admin-text', 'site-reviews'),
                $this->date($check->expires),
                sprintf('<a href="%s" target="_blank">', esc_url('' !== $check->renewalUrl ? $check->renewalUrl : glsr_premium_url('license-keys'))),
                '</a>'
            ), 'error'),
            Verdict::Inactive => $this->text(_x('Your license key is not active for this website. Click Verify License Key to activate it.', 'admin-text', 'site-reviews'), 'warning'),
            Verdict::Exhausted => $this->text(sprintf(
                /* translators: %s: link to the License Keys page */
                _x('Your license key has reached its activation limit. Please visit the %s page of your account and click "Manage Sites".', 'link to License Keys page (admin-text)', 'site-reviews'),
                glsr_premium_link('license-keys')
            ), 'warning'),
            Verdict::Disabled => $this->text(sprintf(
                /* translators: %s: link with the text "contact support" */
                _x('Your license key has been disabled. Please %s for more information.', 'admin-text', 'site-reviews'),
                glsr_premium_link('support', _x('contact support', 'admin-text', 'site-reviews'))
            ), 'error'),
            Verdict::Valid => $this->text(trim($this->expiryMessage($check).' '.$subscription), 'description'),
            default => $this->text(_x('This appears to be an invalid license key for Site Reviews Premium.', 'admin-text', 'site-reviews'), 'error'),
        };
    }

    /**
     * The notice that the row displays above the field.
     */
    protected function noticeCase(array $addons): string
    {
        $state = $this->state();
        if (static::STATE_INSTALLED === $state) {
            return 'installed';
        }
        if (static::STATE_ON_DISK === $state) {
            return 'on-disk';
        }
        if (static::STATE_ACTIVE === $state) {
            return $this->canInstall() ? 'install' : 'download';
        }
        $check = $this->check();
        if (null !== $check && !$check->isReachable()) {
            return 'unreachable';
        }
        if ($this->isInstalled()) {
            return 'unlicensed';
        }
        if (null !== $check) {
            return 'refused';
        }
        if ('' !== $this->key()) { // check for a licensed addon that isn't registered
            return empty($addons) ? 'flagged' : 'flagged-addons';
        }
        return empty($addons) ? 'upsell' : 'upsell-addons';
    }

    protected function subscriptionMessage(string $subscription): string
    {
        if ('' === $subscription) {
            return '';
        }
        if ('active' === $subscription) {
            return _x('Your license subscription is active and will automatically renew.', 'admin-text', 'site-reviews');
        }
        $labels = [
            'cancelled' => _x('cancelled', 'subscription status (admin-text)', 'site-reviews'),
            'completed' => _x('completed', 'subscription status (admin-text)', 'site-reviews'),
            'expired' => _x('expired', 'subscription status (admin-text)', 'site-reviews'),
            'failing' => _x('failing', 'subscription status (admin-text)', 'site-reviews'),
            'pending' => _x('pending', 'subscription status (admin-text)', 'site-reviews'),
            'trialling' => _x('trialling', 'subscription status (admin-text)', 'site-reviews'),
        ];
        /* translators: %s: the subscription status */
        return sprintf(_x('Your license subscription is %s and will not automatically renew.', 'admin-text', 'site-reviews'), $labels[$subscription] ?? $subscription);
    }

    /**
     * @return array{text: string, type: string}
     */
    protected function text(string $text, string $type = 'description'): array
    {
        return compact('text', 'type');
    }
}
