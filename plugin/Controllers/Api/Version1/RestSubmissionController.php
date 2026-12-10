<?php

namespace GeminiLabs\SiteReviews\Controllers\Api\Version1;

use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Controllers\Api\Version1\Schema\ArgumentSchema;
use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Modules\Captcha;

class RestSubmissionController extends AbstractRestController
{
    /**
     * @return true|\WP_Error
     */
    public function checkSubmissionPermission(\WP_REST_Request $request)
    {
        return $this->lock('submit-review');
    }

    public function createSubmission(\WP_REST_Request $request): \WP_REST_Response
    {
        $command = new CreateReview($this->formRequest($request, 'submit-review'));
        $command->handle();
        return $this->respond($command->response(), $command->successful() ? 201 : 400);
    }

    public function registerRoutes(): void
    {
        $args = [
            glsr()->id => [
                'additionalProperties' => ArgumentSchema::value(),
                'description' => 'The fields submitted by the review form.',
                'maxProperties' => Limits::PROPERTIES,
                'properties' => [
                    '_pagination_atts' => ArgumentSchema::attributes(['url' => ['maxLength' => Limits::URL, 'type' => 'string']]),
                    '_reviews_atts' => ArgumentSchema::attributes(),
                    '_summary_atts' => ArgumentSchema::attributes(),
                ],
                'required' => true,
                'type' => 'object',
            ],
        ];
        if ($tokenField = glsr(Captcha::class)->tokenField()) {
            $args[$tokenField] = [ // the captcha's answer, read by formRequest()
                'maxLength' => Limits::TOKEN,
                'type' => 'string',
            ];
        }
        register_rest_route($this->restNamespace(), '/submissions', [
            [
                'args' => $args,
                'callback' => [$this, 'createSubmission'],
                'methods' => \WP_REST_Server::CREATABLE,
                'permission_callback' => [$this, 'checkSubmissionPermission'],
            ],
        ]);
    }
}
