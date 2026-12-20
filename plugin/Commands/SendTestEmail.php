<?php

namespace GeminiLabs\SiteReviews\Commands;

use GeminiLabs\SiteReviews\Commands\Verification\SendVerificationEmail;
use GeminiLabs\SiteReviews\Modules\Email;
use GeminiLabs\SiteReviews\Modules\Html\Builder;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Review;
use GeminiLabs\SiteReviews\Sample;

/**
 * Send the notification or verification email of the sample review to an address.
 */
class SendTestEmail extends AbstractCommand
{
    public string $email;
    public string $message;
    public string $to;

    protected string $notice = '';

    /**
     * @param string $email   notification or verification
     * @param string $message the template as it is in the editor
     */
    public function __construct(string $email, string $message, string $to)
    {
        $this->email = $email;
        $this->message = $message;
        $this->to = $to;
    }

    public function handle(): void
    {
        $review = glsr(Sample::class)->review();
        $email = glsr(Email::class)->compose($this->buildEmail($review), [
            'review' => $review,
        ]);
        if (!$email->send()) {
            /* translators: %s: link to the Console page */
            $this->notice = sprintf(_x('The email could not be sent, check the %s page for errors.', 'link to Console page (admin-text)', 'site-reviews'),
                glsr_admin_link('tools.console')
            );
            return;
        }
        /* translators: %s: email address */
        $this->notice = sprintf(_x('Test email sent to %s.', 'admin-text', 'site-reviews'), esc_html($this->to));
        $this->pass();
    }

    public function response(): array
    {
        return [
            'message' => $this->notice,
        ];
    }

    protected function buildEmail(Review $review): array
    {
        $email = 'verification' === $this->email
            ? (new SendVerificationEmail($review, home_url('/')))->buildEmail($this->to)
            : (new SendNotification($review))->buildEmail();
        return [
            'message' => $this->sanitizedMessage(),
            'subject' => sprintf('[%s] %s', _x('Test', 'admin-text', 'site-reviews'), $email['subject']),
            'template-tags' => $this->sampleTags($email['template-tags']),
            'to' => $this->to,
        ];
    }

    /**
     * The tags with the value of each tag that a review in memory can't fill.
     */
    protected function sampleTags(array $tags): array
    {
        $sample = glsr(Sample::class);
        $reviewsUrl = glsr_admin_url();
        $title = esc_html($sample->post()->post_title);
        $values = [
            'approve_url' => $reviewsUrl,
            'edit_url' => $reviewsUrl,
            'review_assigned_links' => sprintf('<a href="%s">%s</a>', esc_url(home_url('/')), $title),
            'review_assigned_posts' => $title,
            'review_assigned_users' => esc_html($sample->user()->display_name),
            'review_categories' => esc_html($sample->term()->name),
            'review_link' => glsr(Builder::class)->a([ // @compat v6
                'href' => esc_url($reviewsUrl),
                'text' => __('Edit Review', 'site-reviews'),
            ]),
        ];
        return array_merge($tags, array_intersect_key($values, $tags));
    }

    protected function sanitizedMessage(): string
    {
        $setting = 'verification' === $this->email
            ? 'request_verification_message'
            : 'notification_message';
        $sanitizer = glsr()->settings("settings.general.{$setting}")['sanitizer'];
        $values = (new Sanitizer(['message' => $this->message], ['message' => $sanitizer]))->run();
        return trim($values['message']);
    }
}
