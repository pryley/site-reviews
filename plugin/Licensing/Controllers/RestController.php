<?php

namespace GeminiLabs\SiteReviews\Licensing\Controllers;

use GeminiLabs\SiteReviews\Controllers\Api\Version1\AbstractRestController;
use GeminiLabs\SiteReviews\Licensing\Commands\Authorize;
use GeminiLabs\SiteReviews\Licensing\Commands\Deactivate;
use GeminiLabs\SiteReviews\Licensing\Commands\Install;
use GeminiLabs\SiteReviews\Licensing\Commands\Verify;
use GeminiLabs\SiteReviews\Limits;
use GeminiLabs\SiteReviews\Request;

class RestController extends AbstractRestController
{
    /**
     * @return true|\WP_Error
     */
    public function checkConnectPermission(\WP_REST_Request $request)
    {
        if (!is_user_logged_in()) {
            return $this->refuse('not_logged_in',
                __('You must be logged in to do this.', 'site-reviews'), 401
            );
        }
        return $this->lock('premium-connect');
    }

    /**
     * The store's call is anonymous so it only will work with an authorized token.
     *
     * @return true|\WP_Error
     */
    public function checkInstallPermission(\WP_REST_Request $request)
    {
        return $this->lock('premium-install');
    }

    /**
     * @return true|\WP_Error
     */
    public function checkLicensePermission(\WP_REST_Request $request)
    {
        if (!is_user_logged_in()) {
            return $this->refuse('not_logged_in',
                __('You must be logged in to do this.', 'site-reviews'), 401
            );
        }
        return $this->lock('premium-license');
    }

    public function connect(\WP_REST_Request $request): \WP_REST_Response
    {
        $command = new Authorize();
        $command->handle();
        return $this->respond($command->response(), $command->status);
    }

    public function deactivate(\WP_REST_Request $request): \WP_REST_Response
    {
        $command = new Deactivate(new Request([
            'delete' => $request->get_param('delete'),
        ]));
        $command->handle();
        return $this->respond($command->response(), $command->status);
    }

    public function install(\WP_REST_Request $request): \WP_REST_Response
    {
        $command = new Install(new Request([
            'token' => $request->get_param('token'),
        ]));
        $command->handle();
        return $this->respond($command->response(), $command->status);
    }

    public function registerRoutes(): void
    {
        register_rest_route($this->restNamespace(), '/premium/license', [
            [
                'args' => [
                    'license' => [
                        'description' => 'The premium license key.',
                        'maxLength' => Limits::KEY,
                        'required' => true,
                        'type' => 'string',
                    ],
                ],
                'callback' => [$this, 'verify'],
                'methods' => \WP_REST_Server::CREATABLE,
                'permission_callback' => [$this, 'checkLicensePermission'],
            ],
            [
                'args' => [
                    'delete' => [
                        'default' => false,
                        'description' => 'Whether to clear the saved key as well as deactivating it.',
                        'type' => 'boolean',
                    ],
                ],
                'callback' => [$this, 'deactivate'],
                'methods' => \WP_REST_Server::DELETABLE,
                'permission_callback' => [$this, 'checkLicensePermission'],
            ],
        ]);
        register_rest_route($this->restNamespace(), '/premium/connect', [
            [
                'callback' => [$this, 'connect'],
                'methods' => \WP_REST_Server::CREATABLE,
                'permission_callback' => [$this, 'checkConnectPermission'],
            ],
        ]);
        register_rest_route($this->restNamespace(), '/premium/install', [
            [
                'args' => [
                    'token' => [
                        'description' => 'The one-time token premium/connect made for the store.',
                        'maxLength' => Limits::KEY,
                        'required' => true,
                        'type' => 'string',
                    ],
                ],
                'callback' => [$this, 'install'],
                'methods' => \WP_REST_Server::CREATABLE,
                'permission_callback' => [$this, 'checkInstallPermission'],
            ],
        ]);
    }

    public function verify(\WP_REST_Request $request): \WP_REST_Response
    {
        $command = new Verify(new Request([
            'license' => $request->get_param('license'),
        ]));
        $command->handle();
        return $this->respond($command->response(), $command->status);
    }
}
