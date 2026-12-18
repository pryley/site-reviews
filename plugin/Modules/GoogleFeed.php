<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Helpers\Arr;

/**
 * The Google product reviews feed: its file, its schedule and the post types it covers.
 */
class GoogleFeed
{
    public const FILENAME = 'google-product-reviews.xml';
    public const QUEUED_ACTION = 'queue/google-feed';

    /**
     * Stop writing the reviews of a post type.
     */
    public function disable(string $postType): void
    {
        if (!$this->isEnabled()) {
            return;
        }
        $postTypes = array_diff($this->postTypes(), [$postType]);
        if (empty($postTypes)) {
            $this->remove();
            return;
        }
        $this->update(['post_types' => array_values($postTypes)]);
    }

    /**
     * Write the reviews of a post type once a day.
     */
    public function enable(string $postType): void
    {
        $postTypes = $this->postTypes();
        if (!in_array($postType, $postTypes)) {
            $postTypes[] = $postType;
            $this->update(['post_types' => $postTypes]);
            glsr(Queue::class)->cancelAll(static::QUEUED_ACTION); // write the new reviews today
        }
        $this->schedule();
    }

    public function isEnabled(): bool
    {
        return !empty($this->postTypes());
    }

    /**
     * Check that the store of every post type is running.
     */
    public function isReady(): bool
    {
        $postTypes = glsr()->filterArray('google-feed/post_types', []);
        return empty(array_diff($this->postTypes(), $postTypes));
    }

    public function path(): string
    {
        return $this->directory('basedir').static::FILENAME;
    }

    /**
     * @return string[]
     */
    public function postTypes(): array
    {
        return $this->state()['post_types'];
    }

    /**
     * Delete the file, its schedule and its state.
     */
    public function remove(): void
    {
        glsr(Queue::class)->cancelAll(static::QUEUED_ACTION);
        foreach ([$this->path(), $this->tempPath()] as $path) {
            if (is_file($path)) {
                wp_delete_file($path);
            }
        }
        delete_option($this->optionKey());
    }

    /**
     * Schedule the daily write unless it is scheduled already.
     */
    public function schedule(): void
    {
        $timestamp = time() + \MINUTE_IN_SECONDS; // let requests that began before the save finish
        glsr(Queue::class)->recurring($timestamp, \DAY_IN_SECONDS, static::QUEUED_ACTION, [], true);
    }

    /**
     * @return array{
     *     count: int, // the reviews in the file
     *     has_error: bool, // if the last write failed
     *     pending: int, // the reviews written so far by the current run
     *     post_types: string[],
     *     run: int, // when the current run started
     *     written: int, // when the file was last completed
     * }
     */
    public function state(): array
    {
        $state = Arr::consolidate(get_option($this->optionKey()));
        return [
            'count' => (int) ($state['count'] ?? 0),
            'has_error' => (bool) ($state['has_error'] ?? false),
            'pending' => (int) ($state['pending'] ?? 0),
            'post_types' => array_values(array_filter((array) ($state['post_types'] ?? []), 'is_string')),
            'run' => (int) ($state['run'] ?? 0),
            'written' => (int) ($state['written'] ?? 0),
        ];
    }

    /**
     * The text under the setting that enables the feed.
     */
    public function status(): string
    {
        $state = $this->state();
        if ($state['has_error']) {
            return esc_html_x('The feed file could not be written. Check that your uploads folder is writable.', 'admin-text', 'site-reviews');
        }
        $lines = [
            sprintf('<code>%s</code>', esc_url($this->url())),
            esc_html_x('Add this address to Google Merchant Center as a product reviews source.', 'admin-text', 'site-reviews'),
        ];
        if (!empty($state['written'])) {
            $lines[] = sprintf(
                /* translators: 1: date, 2: time, 3: number of reviews */
                esc_html(_nx('Written %1$s at %2$s with %3$s review.', 'Written %1$s at %2$s with %3$s reviews.', $state['count'], 'admin-text', 'site-reviews')),
                esc_html(wp_date(get_option('date_format'), $state['written'])),
                esc_html(wp_date(get_option('time_format'), $state['written'])),
                esc_html(number_format_i18n($state['count']))
            );
        } elseif ($this->isReady()) {
            $lines[] = esc_html_x('The file is being written.', 'admin-text', 'site-reviews');
        }
        if (!$this->isReady()) {
            $lines[] = esc_html_x('Updates are paused because the store plugin, its integration or its product reviews are disabled.', 'admin-text', 'site-reviews');
        }
        return implode('<br>', $lines);
    }

    public function tempPath(): string
    {
        return $this->directory('basedir').'temp/'.static::FILENAME;
    }

    public function update(array $state): void
    {
        update_option($this->optionKey(), wp_parse_args($state, $this->state()), false); // don't autoload
    }

    public function url(): string
    {
        return $this->directory('baseurl').static::FILENAME;
    }

    /**
     * The path or URL of uploads/site-reviews with a trailing slash.
     */
    protected function directory(string $key): string
    {
        $uploads = wp_upload_dir();
        return trailingslashit(trailingslashit($uploads[$key]).glsr()->id);
    }

    protected function optionKey(): string
    {
        return glsr()->prefix.'google_feed';
    }
}
