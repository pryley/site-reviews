<?php

namespace GeminiLabs\SiteReviews\Commands;

use GeminiLabs\SiteReviews\Arguments;
use GeminiLabs\SiteReviews\Contracts\FormContract;
use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Defaults\AdditionalFieldsDefaults;
use GeminiLabs\SiteReviews\Defaults\CreateReviewDefaults;
use GeminiLabs\SiteReviews\Defaults\CustomFieldsDefaults;
use GeminiLabs\SiteReviews\Defaults\SiteReviewsDefaults;
use GeminiLabs\SiteReviews\Defaults\SiteReviewsSummaryDefaults;
use GeminiLabs\SiteReviews\Defaults\SubmittedFieldsDefaults;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Helpers\Url;
use GeminiLabs\SiteReviews\Modules\Avatar;
use GeminiLabs\SiteReviews\Modules\Html\ReviewForm;
use GeminiLabs\SiteReviews\Modules\Validator\AkismetValidator;
use GeminiLabs\SiteReviews\Modules\Validator\BlacklistValidator;
use GeminiLabs\SiteReviews\Modules\Validator\CustomValidator;
use GeminiLabs\SiteReviews\Modules\Validator\DefaultValidator;
use GeminiLabs\SiteReviews\Modules\Validator\DuplicateValidator;
use GeminiLabs\SiteReviews\Modules\Validator\FriendlycaptchaV2Validator;
use GeminiLabs\SiteReviews\Modules\Validator\FriendlycaptchaValidator;
use GeminiLabs\SiteReviews\Modules\Validator\HcaptchaValidator;
use GeminiLabs\SiteReviews\Modules\Validator\HoneypotValidator;
use GeminiLabs\SiteReviews\Modules\Validator\LengthValidator;
use GeminiLabs\SiteReviews\Modules\Validator\PermissionValidator;
use GeminiLabs\SiteReviews\Modules\Validator\ProcaptchaValidator;
use GeminiLabs\SiteReviews\Modules\Validator\RecaptchaV2InvisibleValidator;
use GeminiLabs\SiteReviews\Modules\Validator\RecaptchaV3Validator;
use GeminiLabs\SiteReviews\Modules\Validator\ReviewLimitsValidator;
use GeminiLabs\SiteReviews\Modules\Validator\SignatureValidator;
use GeminiLabs\SiteReviews\Modules\Validator\TurnstileValidator;
use GeminiLabs\SiteReviews\Modules\Validator\ValidateForm;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Review;
use GeminiLabs\SiteReviews\Shortcodes\SiteReviewsShortcode;
use GeminiLabs\SiteReviews\Shortcodes\SiteReviewsSummaryShortcode;

class CreateReview extends AbstractCommand
{
    public $assigned_posts;
    public $assigned_terms;
    public $assigned_users;
    public $author_id;
    public $avatar;
    public $content;
    public $custom;
    public $date;
    public $date_gmt;
    public $email;
    public $form_id;
    public $ip_address;
    public $is_approved;
    public $is_pinned;
    public $is_verified;
    public $name;
    public $post_id;
    public $rating;
    public $referer;
    public $request;
    public $response;
    public $response_by;
    public $terms;
    public $terms_exist;
    public $title;
    public $type;
    public $url;

    protected bool $isFormSubmission;
    protected Review $review;
    protected ?FormContract $form = null; // the form the review was submitted from
    protected Arguments $validation;

    public function __construct(Request $request, bool $isFormSubmission = true)
    {
        $this->isFormSubmission = $isFormSubmission; // do this before normalizing the request
        $this->request = $this->normalize($request); // IP address is set here
        $this->setProperties(); // do this after setting the request
        $this->review = new Review($this->toArray(), false); // don't init
        $this->validation = new Arguments();
        $this->custom = $this->custom();
        $this->type = $this->type();
        $this->avatar = $this->avatar(); // do this last
    }

    public function __clone()
    {
        $this->request = clone $this->request;
    }

    public function handle(): void
    {
        if ($this->validateForm()) {
            $this->create(); // public form submission
        }
    }

    public function isBlacklisted(): bool
    {
        return $this->validation->cast('blacklisted', 'bool') && 'local' === $this->type;
    }

    /**
     * If the review comes from an actual review form.
     */
    public function isFormSubmission(): bool
    {
        return $this->isFormSubmission;
    }

    public function meta(): array
    {
        $additional = array_filter(
            glsr(AdditionalFieldsDefaults::class)->restrict($this->request->toArray())
        );
        if (empty($additional['response'])) {
            unset($additional['response_by']);
        }
        $custom = Arr::prefixKeys($this->custom(), 'custom_');
        $meta = array_merge($additional, $custom, $this->submitted());
        return Arr::prefixKeys($meta, '_');
    }

    public function referer(): string
    {
        if ($referer = $this->redirect($this->referer)) {
            return $referer;
        }
        glsr_log()->warning('The form referer ($_SERVER[REQUEST_URI]) was empty.')->debug($this->request);
        return Url::home();
    }

    public function reloadedReviews(): string
    {
        $args = array_diff_key( // remove the guarded shortcode options
            $this->request->cast('_reviews_atts', 'array'),
            array_flip(glsr(SiteReviewsDefaults::class)->property('guarded'))
        );
        if (!empty($args) && $this->review->is_approved) {
            $paginationArgs = $this->request->cast('_pagination_atts', 'array');
            glsr()->store(glsr()->paged_handle, $paginationArgs); // Same store as FetchPagedReviews
            return glsr(SiteReviewsShortcode::class)
                ->normalize($args, $args['from'] ?? 'shortcode')
                ->buildTemplate();
        }
        return '';
    }

    public function reloadedSummary(): string
    {
        $args = array_diff_key( // remove the guarded shortcode options
            $this->request->cast('_summary_atts', 'array'),
            array_flip(glsr(SiteReviewsSummaryDefaults::class)->property('guarded'))
        );
        if (!empty($args) && $this->review->is_approved) {
            return glsr(SiteReviewsSummaryShortcode::class)
                ->build($args, $args['from'] ?? 'shortcode');
        }
        return '';
    }

    public function response(): array
    {
        return [
            'errors' => $this->validation->array('errors'),
            'html' => (string) $this->review,
            'message' => $this->validation->cast('message', 'string'),
            'redirect' => $this->redirect(),
            'review' => $this->review->toArray(['email', 'ip_address']),
            'reviews' => $this->reloadedReviews(),
            'summary' => $this->reloadedSummary(),
            'success' => $this->successful(),
        ];
    }

    public function review(): Review
    {
        return $this->review;
    }

    public function submitted(): array
    {
        $values = glsr(SubmittedFieldsDefaults::class)->filter($this->request->toArray());
        return [
            'submitted' => $values, // saves the original submitted data in metadata
            'submitted_hash' => md5(maybe_serialize($values)),
        ];
    }

    public function successful(): bool
    {
        return false === $this->validation->failed;
    }

    public function toArray(): array
    {
        $properties = (new \ReflectionClass($this))->getProperties(\ReflectionProperty::IS_PUBLIC);
        $values = [];
        foreach ($properties as $property) {
            $values[$property->getName()] = $property->getValue($this);
        }
        $values = glsr()->filterArray('create/review-values', $values, $this);
        return glsr(CreateReviewDefaults::class)->merge($values); // don't restrict values
    }

    public function validateForm(): bool
    {
        $this->form = new ReviewForm([], $this->request->toArray());
        $validator = glsr(ValidateForm::class)->validate($this, [
            LengthValidator::class,
            DefaultValidator::class,
            CustomValidator::class,
            SignatureValidator::class,
            PermissionValidator::class,
            DuplicateValidator::class,
            HoneypotValidator::class,
            ReviewLimitsValidator::class,
            BlacklistValidator::class,
            AkismetValidator::class,
            FriendlycaptchaValidator::class,
            FriendlycaptchaV2Validator::class,
            HcaptchaValidator::class,
            ProcaptchaValidator::class,
            RecaptchaV2InvisibleValidator::class,
            RecaptchaV3Validator::class,
            TurnstileValidator::class,
        ], $this->form);
        $this->validation = $validator->result();
        return $validator->isValid();
    }

    /**
     * Validate a request that was not submitted from a form, as glsr_create_review() does.
     */
    public function validateRequest(): bool
    {
        $command = clone $this;
        $excluded = array_keys(array_diff_key(
            Arr::consolidate(glsr()->settings('settings.forms.required')['options'] ?? []),
            $command->request->toArray(),
        ));
        $command->request->merge(compact('excluded'));
        $form = new ReviewForm([], $command->request->toArray());
        $validator = glsr(ValidateForm::class)->validate($command, [ // order is intentional
            LengthValidator::class,
            DefaultValidator::class,
            DuplicateValidator::class,
            CustomValidator::class,
        ], $form);
        if ($validator->isValid()) {
            return true;
        }
        glsr_log()->warning($validator->result()->errors);
        return false;
    }

    protected function avatar(): string
    {
        if (!defined('WP_IMPORTING') && empty($this->avatar)) {
            return glsr(Avatar::class)->generate($this->review);
        }
        return $this->avatar;
    }

    protected function create(): void
    {
        $this->removeUnknownFields();
        $message = __('Your review could not be submitted and the error has been logged. Please notify the site administrator.', 'site-reviews');
        if ($review = glsr(ReviewManager::class)->create($this)) {
            $this->review = $review; // overwrite the dummy review with the submitted review
            $message = $review->is_approved
                ? __('Your review has been submitted!', 'site-reviews')
                : __('Your review has been submitted and is pending approval.', 'site-reviews');
        }
        $this->validation->set('message', $message);
    }

    protected function custom(): array
    {
        $fields = [];
        foreach ($this->request->toArray() as $key => $value) {
            $key = Str::removePrefix($key, 'custom_');
            $fields[$key] = $value;
        }
        return glsr(CustomFieldsDefaults::class)->filter($fields);
    }

    protected function normalize(Request $request): Request
    {
        $isFormSubmission = !defined('WP_IMPORTING') && $this->isFormSubmission;
        if ($isFormSubmission || empty($request->ip_address)) {
            $request->set('ip_address', Helper::clientIp()); // required for Akismet and Blacklist validation
        }
        if ($isFormSubmission) {
            // is_approved is set when the review is created
            $request->set('author_id', get_current_user_id());
            $request->set('avatar', '');
            $request->set('date', '');
            $request->set('date_gmt', '');
            $request->set('geolocation', '');
            $request->set('is_pinned', false);
            $request->set('is_verified', false);
            $request->set('response', '');
            $request->set('response_by', 0);
            $request->set('type', 'local');
            $request->set('verified', '');
            $request->set('verified_on', '');
            $request->set('verified_requested', '');
        }
        glsr()->action('review/request', $request);
        return $request;
    }

    protected function redirect(string $fallback = ''): string
    {
        $redirect = glsr(PostMeta::class)->get($this->post_id, 'redirect_to', 'string');
        $redirect = trim(glsr()->filterString('review/redirect', $redirect, $this, $this->review));
        if (empty($redirect)) {
            $redirect = $fallback;
        }
        return esc_url_raw($redirect, ['http', 'https']);
    }

    /**
     * Remove the submitted values that are not fields of the form or of the review.
     */
    protected function removeUnknownFields(): void
    {
        if (!$this->form instanceof FormContract) {
            return; // the review was not submitted from a form
        }
        $allowed = array_merge(
            array_keys($this->form->configKeyedByName()),
            array_keys(glsr(CreateReviewDefaults::class)->defaults()),
            array_keys(glsr(CreateReviewDefaults::class)->property('mapped')),
            glsr(SubmittedFieldsDefaults::class)->property('guarded'),
        );
        $values = array_filter($this->request->toArray(),
            fn ($key) => in_array(Str::removePrefix((string) $key, 'custom_'), $allowed, true),
            \ARRAY_FILTER_USE_KEY
        );
        $this->request = new Request($values);
        $this->custom = $this->custom();
        $this->review = new Review($this->toArray(), false); // don't init
    }

    protected function setProperties(): void
    {
        $properties = (new \ReflectionClass($this))->getProperties(\ReflectionProperty::IS_PUBLIC);
        $values = glsr(CreateReviewDefaults::class)->restrict($this->request->toArray());
        foreach ($properties as $property) {
            $key = $property->getName();
            if (array_key_exists($key, $values)) {
                $property->setValue($this, $values[$key]);
            }
        }
    }

    protected function type(): string
    {
        $reviewTypes = glsr()->retrieveAs('array', 'review_types');
        return array_key_exists($this->type, $reviewTypes) ? $this->type : 'local';
    }
}
