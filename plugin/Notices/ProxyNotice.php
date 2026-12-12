<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Modules\ClientIp;

class ProxyNotice extends AbstractNotice
{
    protected string $type = 'notice-warning';

    protected function canLoad(): bool
    {
        if (!parent::canLoad()) {
            return false;
        }
        $clientIp = glsr(ClientIp::class);
        if ($clientIp->hasTrustedProxies()) {
            return false;
        }
        // a snippet can add a proxy header to Whip
        return !empty($clientIp->proxyHeader())
            || false !== has_action(glsr()->hookPrefix().'/whip');
    }

    protected function data(): array
    {
        $clientIp = glsr(ClientIp::class);
        $header = $clientIp->proxyHeader();
        return [
            'header' => $clientIp->headers()[$header] ?? $header,
        ];
    }

    /**
     * If the user can use the tool that the notice links to.
     */
    protected function hasPermission(): bool
    {
        return glsr()->hasPermission('tools', 'general');
    }

    protected function isDismissible(): bool
    {
        return false;
    }
}
