<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Helper;

class ApiDefaults extends AbstractDefaults
{
    public array $casts = [
        'blocking' => 'bool',
        'cache' => 'bool',
        'compress' => 'bool',
        'cookies' => 'array',
        'decompress' => 'bool',
        'expiration' => 'int',
        'force' => 'bool',
        'headers' => 'array',
        'max_retries' => 'int',
        'method' => 'string',
        'redirection' => 'int',
        'skip_when_down' => 'bool',
        'sslverify' => 'bool',
        'timeout' => 'int',
    ];

    public array $enums = [
        'method' => ['GET', 'POST', 'HEAD', 'PUT', 'DELETE', 'TRACE', 'OPTIONS', 'PATCH'],
    ];

    public array $sanitize = [
        'expiration' => 'min:1', // ensure that there is a transient expiration
        'max_retries' => 'min:0|max:10',
        'transient_key' => 'slug',
    ];

    protected function defaults(): array
    {
        return [
            'blocking' => true, // if the caller needs the result of the request
            'body' => null,
            'cache' => true, // if the response is cached
            'compress' => false, // if the body is compressed when sent
            'cookies' => [],
            'decompress' => true, // if a compressed response is decompressed
            'expiration' => \DAY_IN_SECONDS,
            'force' => false, // if a cached response is bypassed
            'headers' => [],
            'max_retries' => 0,
            'method' => 'GET',
            'redirection' => 5, // the number of redirects allowed
            'skip_when_down' => false, // if a host that is down should be skipped
            'sslverify' => !Helper::isLocalServer(), // if the SSL certificate is verified
            'timeout' => 5, // seconds the connection stays open
            'transient_key' => 'request',
        ];
    }
}
