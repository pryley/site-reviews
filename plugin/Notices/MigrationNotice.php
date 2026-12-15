<?php

namespace GeminiLabs\SiteReviews\Notices;

use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Modules\Migrate;
use GeminiLabs\SiteReviews\Modules\Queue;

class MigrationNotice extends AbstractNotice
{
    public function isRelevant(): bool
    {
        return glsr(Queue::class)->isPending('queue/migration')
            || glsr(Migrate::class)->isMigrationNeeded()
            || glsr(Database::class)->isMigrationNeeded();
    }

    protected function isDismissible(): bool
    {
        return false;
    }
}
