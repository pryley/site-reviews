<?php

namespace GeminiLabs\SiteReviews\Commands\Review;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Database\Post;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Review;

class ApproveReview extends AbstractCommand
{
    /** @var string */
    public $prevStatus;

    /** @var Review */
    public $review;

    public function __construct(Review $review)
    {
        $this->prevStatus = $review->status;
        $this->review = $review;
    }

    public function handle(): void
    {
        if ($this->review->is_approved) {
            $this->fail();
            return;
        }
        if (!$this->review->isValid()) {
            glsr_log()->error('Cannot approve review: Invalid review');
            $this->fail();
            return;
        }
        if (!glsr()->can('publish_post', $this->review->ID)) {
            glsr_log()->error('Cannot approve review: Invalid permission.');
            $this->fail();
            return;
        }
        if (!glsr(Post::class)->update($this->review->ID, ['post_status' => 'publish'])) {
            $this->fail();
            return;
        }
        /* translators: %1$s: opening link tag to edit the review, %2$s: closing link tag */
        $message = sprintf(_x('The %1$sreview%2$s was approved successfully.', 'admin-text', 'site-reviews'),
            sprintf('<a href="%s">', esc_url($this->review->editUrl())), '</a>'
        );
        glsr(Notice::class)->addSuccess($message);
    }
}
