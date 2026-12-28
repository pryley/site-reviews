<?php

namespace GeminiLabs\SiteReviews;

use GeminiLabs\SiteReviews\Concerns\HookProxy;
use GeminiLabs\SiteReviews\Contracts\ControllerContract;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Modules\Mutex;
use GeminiLabs\SiteReviews\Modules\Notice;

class Router implements ControllerContract
{
    use HookProxy;

    /**
     * @example /wp-admin/?glsr_=
     *
     * @action admin_init
     */
    public function routeAdminGetRequest(): void
    {
        $request = Request::inputGet();
        if (!empty($request->action)) {
            $this->get('admin', $request);
        }
    }

    /**
     * @action admin_init
     */
    public function routeAdminPostRequest(): void
    {
        $request = Request::inputPost();
        if (!$this->isValidRequest($request)) {
            return;
        }
        check_admin_referer($request->_action); // dies if the _wpnonce field is invalid
        if (!$this->lockRequest($request)) {
            return;
        }
        if ($this->post('admin', $request)) {
            $this->redirect();
        }
    }

    /**
     * @action wp_ajax_glsr_public_action
     * @action wp_ajax_nopriv_glsr_public_action
     */
    public function routePublicAjaxRequest(): void
    {
        $request = Request::inputPost();
        $this->checkAjaxRequest($request);
        $this->checkAjaxNonce($request);
        $this->checkMutexRequest($request);
        $this->post('ajax', $request);
        wp_die();
    }

    /**
     * @example /?glsr_=
     *
     * @action parse_request
     */
    public function routePublicGetRequest(): void
    {
        $request = Request::inputGet();
        if (!empty($request->action)) {
            $this->get('public', $request);
        }
    }

    /**
     * @action init
     */
    public function routePublicPostRequest(): void
    {
        if (glsr()->isAdmin()) {
            return;
        }
        if ($this->isRestRequest()) {
            return; // the REST API handles the submission
        }
        $request = Request::inputPost();
        if (!$this->isValidRequest($request)) {
            return;
        }
        if (!$this->isValidPublicNonce($request)) {
            return;
        }
        if (!$this->lockRequest($request)) {
            return;
        }
        $this->post('public', $request);
    }

    protected function checkAjaxNonce(Request $request): void
    {
        if (in_array($request->_action, $this->unguardedPublicActions())) {
            return;
        }
        if (empty($request->_nonce)) {
            $this->sendAjaxError('AJAX request is missing a nonce', $request, 400, 'Unauthorized request');
        }
        if (!wp_verify_nonce($request->_nonce, $request->_action)) {
            $this->sendAjaxError('AJAX request failed the nonce check', $request, 403, 'Unauthorized request');
        }
    }

    protected function checkAjaxRequest(Request $request): void
    {
        if (empty($request->_action)) {
            $this->sendAjaxError('AJAX request must include an action', $request, 400, 'Bad Request');
        }
        if (empty($request->_ajax_request)) {
            $this->sendAjaxError('AJAX request is invalid', $request, 400, 'Bad Request');
        }
    }

    protected function checkMutexRequest(Request $request): void
    {
        if (!$this->lockRequest($request)) {
            $this->sendAjaxError('Parallel AJAX request (possible single-packet attack)', $request, 429, 'Too Many Requests');
        }
    }

    protected function get(string $type, Request $request): void
    {
        $hook = "route/get/{$type}/{$request->action}";
        glsr()->action('route/request', $request, $hook); // do this before isRouted()
        if (!$this->isRouted($hook)) {
            glsr_log()->warning("Unknown {$type} router GET request: {$request->action}");
            return;
        }
        if ('admin' === $type && !$this->isPermitted($hook)) {
            return;
        }
        glsr()->action($hook, $request);
    }

    /**
     * If the user has the capability that the admin route asks for.
     */
    protected function isPermitted(string $hook): bool
    {
        $capabilities = glsr()->filterArray('router/admin/capabilities', [
            'route/admin/clear-console' => glsr()->getPermission('tools', 'console'),
            'route/admin/console-level' => glsr()->getPermission('tools', 'console'),
            'route/admin/convert-table-engine' => glsr()->getPermission('settings'),
            'route/admin/download-console' => glsr()->getPermission('tools', 'console'),
            'route/admin/download-csv-template' => glsr()->getPermission('tools', 'general'),
            'route/admin/download-system-info' => glsr()->getPermission('tools', 'system-info'),
            'route/admin/export-reviews' => glsr()->getPermission('tools', 'general'),
            'route/admin/export-settings' => glsr()->getPermission('settings'),
            'route/admin/import-settings' => glsr()->getPermission('settings'),
            'route/admin/ip-address-detection' => glsr()->getPermission('settings'),
            'route/admin/migrate-plugin' => glsr()->getPermission('settings'),
            'route/admin/repair-permissions' => 'edit_users',
            'route/admin/repair-review-relations' => glsr()->getPermission('settings'),
            'route/admin/reset-assigned-meta' => glsr()->getPermission('settings'),
            'route/get/admin/approve' => glsr(Role::class)->capability('publish_posts'),
        ]);
        $capability = $capabilities[$hook] ?? '';
        if (!is_string($capability) || '' === $capability) {
            glsr_log()->warning("The admin route [{$hook}] has no capability set.");
            return false;
        }
        return glsr()->can($capability);
    }

    /**
     * If anything is listening on the route.
     */
    protected function isRouted(string $hook): bool
    {
        return false !== has_action(glsr()->id."/{$hook}");
    }

    protected function isRestRequest(): bool
    {
        // REST_REQUEST is not defined on init
        if (!empty(filter_input(\INPUT_GET, 'rest_route'))) {
            return true; // the REST URL of plain permalinks
        }
        // plain permalinks give rest_url() the /index.php path
        if (!get_option('permalink_structure')) {
            return false;
        }
        $restPath = (string) parse_url(rest_url(), \PHP_URL_PATH);
        if (in_array($restPath, ['', '/'])) {
            return false; // a filter left rest_url() without a path
        }
        // wp_fix_server_vars() corrects $_SERVER only
        $requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), \PHP_URL_PATH);
        return str_starts_with($requestPath, $restPath);
    }

    protected function lockRequest(Request $request): bool
    {
        return glsr(Mutex::class)->lock((string) $request->_action);
    }

    protected function isValidPublicNonce(Request $request): bool
    {
        // only a logged in user needs a nonce
        if (is_user_logged_in() && !wp_verify_nonce($request->_nonce, $request->_action)) {
            glsr_log()->warning('nonce check failed for public request')->debug($request);
            return false;
        }
        return true;
    }

    protected function isValidRequest(Request $request): bool
    {
        if (glsr()->prefix.'rest_request' === Helper::filterInput('action')) {
            return false;
        }
        return !empty($request->_action) && empty($request->_ajax_request);
    }

    /**
     * @return bool if the route ran
     */
    protected function post(string $type, Request $request): bool
    {
        $hook = "route/{$type}/{$request->_action}";
        glsr()->action('route/request', $request, $hook); // do this before isRouted()
        if (!$this->isRouted($hook)) {
            glsr_log()->warning("Unknown {$type} router POST request: {$request->_action}");
            return false;
        }
        if ('admin' === $type && !$this->isPermitted($hook)) {
            return false;
        }
        glsr()->action($hook, $request);
        return true;
    }

    /**
     * Store the notices and load the page of the form again.
     */
    protected function redirect(): never
    {
        glsr(Notice::class)->store();
        $requestUri = Cast::toString(wp_unslash($_SERVER['REQUEST_URI'] ?? ''));
        // fall back when a form posts to its page
        wp_safe_redirect(wp_get_referer() ?: $requestUri);
        glsr_exit();
    }

    protected function sendAjaxError(string $error, Request $request, int $errCode, string $message): void
    {
        $data = [
            'code' => $errCode,
            'error' => $error,
            'message' => $message ?: $error,
            'notices' => '',
        ];
        if ('submit-review' === $request->_action) {
            $data['message'] = __('The form could not be submitted. Please notify the site administrator.', 'site-reviews');
        }
        if (429 !== $errCode) {
            glsr_log()->debug($request->toArray());
        }
        wp_send_json_error($data);
    }

    protected function unguardedPublicActions(): array
    {
        return glsr()->filterArray('router/public/unguarded-actions', [
            'approved-review',
            'fetch-paged-reviews',
            'submit-review',
            'verified-review',
        ]);
    }
}
