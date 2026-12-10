<?php

namespace GeminiLabs\SiteReviews\Commands\Review;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Compat\Concerns\ReadsAsArray;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Modules\Html\ReviewForm;
use GeminiLabs\SiteReviews\Modules\Validators\CustomValidator;
use GeminiLabs\SiteReviews\Modules\Validators\DefaultValidator;
use GeminiLabs\SiteReviews\Modules\Validators\LengthValidator;
use GeminiLabs\SiteReviews\Modules\Validators\ValidateForm;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Review;

/**
 * The values that a review is updated with. The request holds the review's ID as review_id.
 */
class UpdateReview extends AbstractCommand implements \ArrayAccess
{
    use ReadsAsArray; // @compat

    protected bool $isFormSubmission;
    protected Request $request;
    protected ?Review $review = null;

    public function __construct(Request $request, bool $isFormSubmission = true)
    {
        $this->isFormSubmission = $isFormSubmission;
        $this->request = $request;
    }

    public function __clone()
    {
        $this->request = clone $this->request;
    }

    public function handle(): void
    {
        $review = glsr(ReviewManager::class)->update($this);
        if (false === $review) {
            $this->fail();
            return;
        }
        $this->review = $review;
    }

    public function isFormSubmission(): bool
    {
        return $this->isFormSubmission;
    }

    /**
     * The updated review, null until the update succeeds.
     */
    public function review(): ?Review
    {
        return $this->review;
    }

    public function reviewId(): int
    {
        return $this->request->cast('review_id', 'int');
    }

    /**
     * The values to update, without the review's ID.
     */
    public function toArray(): array
    {
        return $this->request->toArray(['review_id']);
    }

    /**
     * Validate a request that was not submitted from a form, as glsr_update_review() does.
     */
    public function validateRequest(): bool
    {
        $command = clone $this;
        $form = new ReviewForm(['review_id' => $this->reviewId()], $this->toArray());
        $excluded = [];
        foreach ($form->fields() as $field) {
            $name = (string) $field->original_name;
            if ('' === trim($this->request->cast($name, 'string'))) {
                $excluded[] = $name; // only validate the values that are updated
            }
        }
        $command->request->merge(compact('excluded'));
        $validator = glsr(ValidateForm::class)->validate($command, [ // order is intentional
            LengthValidator::class,
            DefaultValidator::class,
            CustomValidator::class,
        ], $form);
        if ($validator->isValid()) {
            return true;
        }
        glsr_log()->warning($validator->result()->errors);
        return false;
    }
}
