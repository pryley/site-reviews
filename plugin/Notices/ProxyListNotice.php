<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Modules\ClientIp;

class ProxyListNotice extends AbstractNotice
{
    protected string $type = 'notice-warning';

    protected function canLoad(): bool
    {
        if (!parent::canLoad()) {
            return false;
        }
        $clientIp = glsr(ClientIp::class);
        if (empty($clientIp->proxyHeader())) {
            return false;
        }
        // ProxyNotice covers a list without a valid line
        return $clientIp->hasTrustedProxies() && $clientIp->hasUnverifiedProxies();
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
