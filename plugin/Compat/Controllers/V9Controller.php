<?php

namespace GeminiLabs\SiteReviews\Compat\Controllers;

use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Commands\Review\FetchPagedReviews;
use GeminiLabs\SiteReviews\Commands\Review\UpdateReview;
use GeminiLabs\SiteReviews\Controllers\AbstractController;
use GeminiLabs\SiteReviews\Modules\Encryption;
use GeminiLabs\SiteReviews\Request;

class V9Controller extends AbstractController
{
    /**
     * @action site-reviews/route/ajax/approved-review
     */
    public function approvedReviewAjax(Request $request): void
    {
        $reviewId = $request->cast('review_id', 'int');
        $review = glsr_get_review($reviewId);
        if (!$review->isValid() || !$review->is_approved) {
            wp_send_json_error();
        }
        $html = $review->build($request->toArray());
        wp_send_json_success([
            'attributes' => $html->attributes(),
            'review' => (string) $html,
        ]);
    }

    /**
     * @action site-reviews/route/ajax/fetch-paged-reviews
     */
    public function fetchPagedReviewsAjax(Request $request): void
    {
        $this->execute(new FetchPagedReviews($request))->sendJsonResponse();
    }

    /**
     * Run the filter hook that an integration's defaults had before 9.0.0.
     *
     * @param mixed ...$args
     *
     * @return mixed
     */
    public function filterIntegrationDefaults(...$args)
    {
        $hookName = current_filter();
        $oldHookName = preg_replace('|^site-reviews/\w+/|', 'site-reviews/', $hookName);
        return apply_filters_deprecated($oldHookName, $args, '9.0.0', $hookName);
    }

    /**
     * @action wp_enqueue_scripts
     */
    public function filterOptimizeAsset(): void
    {
        foreach (['css', 'js'] as $type) {
            apply_filters_deprecated("site-reviews/optimize/{$type}", [false], '9.0.0', '',
                'Site Reviews no longer combines assets into one file.'
            );
        }
    }

    /**
     * @action site-reviews/route/ajax/submit-review
     */
    public function submitReviewAjax(Request $request): void
    {
        $command = $this->execute(new CreateReview($request));
        $command->sendJsonResponse();
    }

    /**
     * @action site-reviews/route/ajax/verified-review
     */
    public function verifiedReviewAjax(Request $request): void
    {
        $reviewId = $request->cast('review_id', 'int');
        $token = sanitize_text_field($request->get('verified'));
        $token = glsr(Encryption::class)->decrypt($token);
        if (empty($reviewId) || "verified:{$reviewId}" !== $token) {
            wp_send_json_error();
        }
        $review = glsr_get_review($reviewId);
        if ($review->isValid()) {
            $html = $review->build($request->toArray());
            $message = $review->is_approved
                ? __('Thank you, your review has been verified.', 'site-reviews')
                : __('Thank you, your review has been verified and is awaiting approval.', 'site-reviews');
            wp_send_json_success([
                'attributes' => $html->attributes(),
                'message' => $message,
                'review' => (string) $html,
            ]);
        }
        wp_send_json_error();
    }

    /**
     * Pass the values of the update as an array to the callbacks that expect one.
     *
     * @action site-reviews/review/updated
     */
    public function wrapReviewUpdatedCallbacks(): void
    {
        global $wp_filter;
        $hookName = glsr()->id.'/review/updated';
        foreach ($wp_filter[$hookName]->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $id => $callback) {
                $function = $callback['function'];
                if ($callback['accepted_args'] < 2 || !$this->expectsArray($function)) {
                    continue;
                }
                $wp_filter[$hookName]->callbacks[$priority][$id]['function'] = static function (...$args) use ($function) {
                    if (($args[1] ?? null) instanceof UpdateReview) {
                        $args[1] = $args[1]->toArray();
                    }
                    return call_user_func_array($function, $args);
                };
            }
        }
    }

    /**
     * @param mixed $function
     */
    protected function expectsArray($function): bool
    {
        $reflection = $this->reflect($function);
        if (null === $reflection) {
            return false;
        }
        $parameter = $reflection->getParameters()[1] ?? null;
        $type = $parameter ? $parameter->getType() : null;
        if (!$type instanceof \ReflectionNamedType || 'array' !== $type->getName()) {
            return false;
        }
        $name = $reflection->getName();
        if ($reflection instanceof \ReflectionMethod) {
            $name = "{$reflection->class}::{$name}";
        }
        glsr_log()->warning("The second argument of site-reviews/review/updated is the UpdateReview command since 9.0.0, the callback [{$name}] in {$reflection->getFileName()}:{$reflection->getStartLine()} expects an array.");
        return true;
    }

    /**
     * @param mixed $function
     */
    protected function reflect($function): ?\ReflectionFunctionAbstract
    {
        try {
            if (is_string($function) && str_contains($function, '::')) {
                return new \ReflectionMethod(...explode('::', $function, 2));
            }
            if (is_array($function)) {
                return new \ReflectionMethod($function[0], $function[1]);
            }
            if (is_object($function) && !$function instanceof \Closure) {
                return new \ReflectionMethod($function, '__invoke');
            }
            return new \ReflectionFunction($function);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
