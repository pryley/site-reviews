<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Contracts\PluginContract;
use GeminiLabs\SiteReviews\Database\UserMeta;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Modules\Assets\RequestConfig;
use GeminiLabs\SiteReviews\Modules\Html\Builder;
use GeminiLabs\SiteReviews\Modules\Sanitizer;

abstract class AbstractNotice
{
    public const USER_META_KEY = '_glsr_dismissed_notices';

    protected int $priority = 10;
    protected string $type = 'notice';

    /**
     * The plugin or addon that has the template of the notice.
     */
    public function app(): PluginContract
    {
        return glsr();
    }

    /**
     * Save the dismissal for the current user.
     */
    public function dismiss(array $args = []): void
    {
        if (!$this->isMonitored()) {
            return; // only track notices that are monitored
        }
        $userId = get_current_user_id();
        $dismissed = Arr::consolidate(glsr(UserMeta::class)->get($userId, static::USER_META_KEY));
        $dismissed[$this->key()] = wp_parse_args($args, [
            'timestamp' => current_time('timestamp'),
            'version' => $this->deferVersion(),
        ]);
        glsr(UserMeta::class)->set($userId, static::USER_META_KEY, $dismissed);
    }

    /**
     * If the user has permission, the screen is right and the notice isn't dismissed.
     */
    public function isEligible(): bool
    {
        return $this->hasPermission() && $this->isNoticeScreen() && !$this->isDeferred();
    }

    /**
     * If the notice applies to the site right now.
     */
    abstract public function isRelevant(): bool;

    /**
     * The class name without "Notice" in dash case.
     */
    public function key(): string
    {
        return Str::dashCase(
            Str::removeSuffix((new \ReflectionClass($this))->getShortName(), 'Notice')
        );
    }

    /**
     * The path of the template.
     */
    public function path(): string
    {
        return "partials/notices/{$this->key()}";
    }

    /**
     * The position of the notice, lowest first.
     */
    public function priority(): int
    {
        return $this->priority;
    }

    /**
     * Render the notice without checking if it should show.
     */
    public function render(): void
    {
        $notice = $this->app()->build($this->path(), $this->data());
        if ('popup' === $this->type()) {
            $notice = glsr(Builder::class)->div($notice);
        }
        echo glsr(Builder::class)->div([
            'class' => $this->classAttr(),
            'data-notice' => $this->key(),
            'text' => $notice,
        ]);
        if ($this->isDismissible() && !wp_script_is(glsr()->id.'/admin', 'enqueued')) {
            $this->enqueueScript();
        }
    }

    /**
     * The type: banner, notice, notice-error, notice-info, notice-success, notice-warning or popup.
     */
    public function type(): string
    {
        return $this->type;
    }

    /**
     * The class attribute of the notice.
     */
    protected function classAttr(): string
    {
        $classAttr = [
            'glsr-notice',
        ];
        if ($this->isDismissible()) {
            $classAttr[] = 'is-dismissible';
        }
        if (in_array($this->type(), ['banner', 'popup'])) {
            $classAttr[] = "glsr-notice--{$this->type()}";
        } else {
            $classAttr[] = "notice {$this->type()}";
        }
        $classAttr = implode(' ', $classAttr);
        return glsr(Sanitizer::class)->sanitizeAttrClass($classAttr);
    }

    /**
     * The values for the template.
     */
    protected function data(): array
    {
        return [];
    }

    /**
     * The seconds until a dismissed notice returns or 0 if time doesn't bring it back.
     */
    protected function deferInterval(): int
    {
        return 0;
    }

    /**
     * The plugin version to save with a dismissal. The notice returns in a later one.
     */
    protected function deferVersion(): string
    {
        return '';
    }

    /**
     * The saved dismissal of the current user.
     *
     * @return array<string, mixed>
     */
    protected function dismissal(): array
    {
        $dismissed = Arr::consolidate(glsr(UserMeta::class)->get(get_current_user_id(), static::USER_META_KEY));
        return Arr::consolidate($dismissed[$this->key()] ?? []);
    }

    /**
     * Enqueue the script that dismisses the notice.
     */
    protected function enqueueScript(): void
    {
        $handle = glsr()->id.'/notices';
        if (wp_script_is($handle, 'enqueued')) {
            return;
        }
        wp_enqueue_script($handle, glsr()->url('assets/scripts/admin/notices.js'), [], glsr()->version, [
            'in_footer' => true,
            'strategy' => 'defer',
        ]);
        wp_add_inline_script($handle, glsr(RequestConfig::class)->inlineScript(), 'before');
    }

    /**
     * If the current user is allowed to see the notice.
     */
    protected function hasPermission(): bool
    {
        return glsr()->hasPermission('notices', $this->key());
    }

    /**
     * If the notice is dismissed and not due to return.
     */
    protected function isDeferred(): bool
    {
        if (!$this->isMonitored()) {
            return false;
        }
        $dismissal = $this->dismissal();
        if (empty($dismissal)) {
            return false;
        }
        if ($version = glsr(Sanitizer::class)->sanitizeVersion($dismissal['version'] ?? '')) {
            if (Helper::isVersion($this->deferVersion(), '>', $version)) {
                return false;
            }
        }
        if ($timestamp = glsr(Sanitizer::class)->sanitizeTimestamp($dismissal['timestamp'] ?? '')) {
            $deferInterval = $this->deferInterval();
            $deferredTimestamp = (int) $timestamp + $deferInterval;
            if (!empty($deferInterval) && current_time('timestamp') > $deferredTimestamp) {
                return false;
            }
        }
        return true;
    }

    /**
     * If the notice has an X to close it.
     */
    protected function isDismissible(): bool
    {
        return true;
    }

    /**
     * If a dismissal should be saved.
     */
    protected function isMonitored(): bool
    {
        return false;
    }

    /**
     * If the notice belongs on the current screen.
     */
    protected function isNoticeScreen(): bool
    {
        $screen = glsr_current_screen();
        if (!str_starts_with($screen->post_type, glsr()->post_type)) {
            return false;
        }
        if ('popup' !== $this->type()) {
            return true;
        }
        if ('post' === $screen->base) {
            return false;
        }
        if (str_ends_with($screen->base, '-premium')) {
            return false;
        }
        if (!glsr()->filterBool('flyoutmenu/enabled', true)) {
            return false;
        }
        return true;
    }
}
