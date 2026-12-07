<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Contracts\WebhookContract;
use GeminiLabs\SiteReviews\Defaults\DiscordDefaults;
use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Review;

/**
 * @see https://message.style/app/
 */
class Discord implements WebhookContract
{
    /**
     * @var array
     */
    public $args;

    /**
     * @var array
     */
    public $notification;

    /**
     * @var Review
     */
    public $review;

    /**
     * @var string
     */
    public $webhook;

    public function __construct()
    {
        $this->webhook = glsr_get_option('general.notification_discord');
    }

    /**
     * @return static
     */
    public function compose(Review $review, array $args)
    {
        if (empty($this->webhook)) {
            return $this;
        }
        $this->args = glsr(DiscordDefaults::class)->restrict($args);
        $this->review = $review;
        $notification = [
            'allowed_mentions' => ['parse' => []], // a review mentions nobody
            'content' => $this->args['header'],
            'embeds' => [
                [
                    'color' => $this->args['color'],
                    'description' => $this->description(), // rating and content
                    'fields' => $this->fields(),
                    'title' => $this->title(),
                    // 'url' => '',
                ],
            ],
        ];
        $this->notification = glsr()->filterArray('discord/notification', $notification, $this);
        return $this;
    }

    /**
     * The text with each of Discord's markdown characters escaped.
     */
    public static function escaped(string $text): string
    {
        return addcslashes($text, '\\*_~`|#-[]()>');
    }

    public function send(): bool
    {
        if (empty($this->webhook)) {
            $result = new \WP_Error('discord', 'Discord notification was not sent: missing webhook');
        } else {
            $result = wp_safe_remote_post($this->webhook, [
                'blocking' => false,
                'body' => wp_json_encode($this->notification),
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
            ]);
        }
        if (is_wp_error($result)) {
            glsr_log()->error($result->get_error_message())->debug($this->notification);
            return false;
        }
        return true;
    }

    protected function assignedLinks(): string
    {
        if (empty($this->args['assigned_links'])) {
            return '';
        }
        /* translators: %s: links to the posts the review is assigned to */
        return sprintf(__('Review of %s', 'site-reviews'), $this->args['assigned_links']);
    }

    protected function description(): string
    {
        $parts = [
            $this->rating(),
            $this->assignedLinks(),
            static::escaped(Text::decode($this->review->content)),
        ];
        $parts = array_filter($parts);
        $description = implode(\PHP_EOL.\PHP_EOL, $parts);
        // Discord allows a maximum of 2000 characters
        $description = trim(mb_substr($description, 0, 1999));
        if (1999 === mb_strlen($description)) {
            return rtrim($description, '.').'…';
        }
        return $description;
    }

    protected function fields(): array
    {
        $fields = [
            'name' => [
                'name' => 'Name',
                'value' => static::escaped(Text::decode($this->review->name)),
                'inline' => true,
            ],
            'email' => [
                'name' => 'Email',
                'value' => $this->review->email,
                'inline' => true,
            ],
            'ip_address' => [
                'name' => 'IP Address',
                'value' => $this->review->ip_address,
                'inline' => true,
            ],
        ];
        $fields = glsr()->filterArray('discord/fields', $fields, $this->review);
        $fields['moderation_links'] = [
            'name' => ' ', // because a minimum of 1 char is required
            'value' => $this->moderationLinks(),
            'inline' => false,
        ];
        return array_values($fields);
    }

    protected function moderationLinks(): string
    {
        $links = [];
        if (!$this->review->is_approved) {
            $links[] = sprintf('[%s](%s)', __('Approve Review', 'site-reviews'), $this->review->approveUrl());
        }
        $links[] = sprintf('[%s](%s)', __('Edit Review', 'site-reviews'), $this->review->editUrl());
        return implode(' | ', $links);
    }

    protected function rating(): string
    {
        $max = Rating::max();
        $solidStars = str_repeat('★', $this->review->rating);
        $emptyStars = str_repeat('☆', max(0, $max - $this->review->rating));
        $stars = $solidStars.$emptyStars;
        return glsr()->filterString('discord/stars', $stars, $this->review->rating, $max);
    }

    protected function title(): string
    {
        $title = Text::decode(trim($this->review->title));
        return empty($title)
            ? __('(no title)', 'site-reviews')
            : static::escaped($title);
    }
}
