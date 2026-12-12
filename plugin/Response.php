<?php

namespace GeminiLabs\SiteReviews;

use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use WpOrg\Requests\Utility\CaseInsensitiveDictionary;

class Response
{
    public array $body = [];
    public int $code = 0;
    public bool $error = false;
    public string $message = '';
    public ?\WP_HTTP_Requests_Response $response = null;
    public ?CaseInsensitiveDictionary $headers = null;

    /**
     * @param array|\WP_Error $request
     */
    public function __construct($request = [])
    {
        if (empty($request)) {
            return;
        }
        if (is_wp_error($request)) {
            $this->body = [];
            $this->code = 0;
            $this->error = true;
            $this->headers = new CaseInsensitiveDictionary([]);
            $this->message = $request->get_error_message();
            $this->response = null;
            glsr_log()->error($this->message);
            return;
        }
        $responseBody = wp_remote_retrieve_body($request);
        $body = json_decode($responseBody, true);
        if (json_last_error() !== \JSON_ERROR_NONE) {
            $body = [
                'result' => $responseBody,
            ];
        }
        $headers = wp_remote_retrieve_headers($request);
        if (empty($headers)) {
            $headers = new CaseInsensitiveDictionary([]);
        }
        $this->body = Cast::toArray($body);
        $this->code = Cast::toInt(wp_remote_retrieve_response_code($request));
        $this->headers = $headers;
        $this->message = Arr::getAs('string', $this->body, 'message', wp_remote_retrieve_response_message($request));
        $this->response = $request['http_response'] ?? null;
    }

    public function body(): array
    {
        return $this->unserialized($this->body);
    }

    public function data(): array
    {
        return $this->unserialized(Arr::getAs('array', $this->body, 'data'));
    }

    public function failed(): bool
    {
        return !$this->successful();
    }

    public function shouldRetry(): bool
    {
        return 429 === $this->code // too many requests
            || $this->code >= 500; // server errors
    }

    public function successful(): bool
    {
        return false === $this->error
            && $this->code >= 200
            && $this->code <= 299;
    }

    /**
     * The failed response of a request to a host that is being skipped.
     */
    public static function unreachable(string $message): Response
    {
        $response = new static();
        $response->error = true;
        $response->headers = new CaseInsensitiveDictionary([]);
        $response->message = $message;
        return $response;
    }

    /**
     * The values with any serialized PHP unserialized.
     * Some APIs send values as serialized PHP. The bytes arrive over the network, so
     * they must never restore an object: unserialize() runs its magic methods first.
     */
    protected function unserialized(array $values): array
    {
        return array_map(function ($value) {
            if (!is_serialized($value)) {
                return $value;
            }
            return @unserialize(trim($value), ['allowed_classes' => false]);
        }, $values);
    }
}
