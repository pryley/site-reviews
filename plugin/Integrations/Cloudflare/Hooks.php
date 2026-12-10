<?php

namespace GeminiLabs\SiteReviews\Integrations\Cloudflare;

use GeminiLabs\SiteReviews\Integrations\AbstractHooks;

class Hooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(Controller::class, [
            ['filterPurgeActions', 'cloudflare_purge_url_actions'],
            ['filterPurgeEverythingActions', 'cloudflare_purge_everything_actions'],
        ]);
    }
}
