<?php

namespace GeminiLabs\SiteReviews\Hooks;

use GeminiLabs\SiteReviews\Controllers\QueueController;

class QueueHooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(QueueController::class, [
            ['cleanupAfterExport', 'site-reviews/queue/export/cleanup'],
            ['geolocateReview', 'site-reviews/queue/geolocation'],
            ['geolocateReviews', 'site-reviews/queue/geolocations'],
            ['recalculateAssignmentMeta', 'site-reviews/queue/recalculate-meta'],
            ['restoreGoogleFeed', 'action_scheduler_ensure_recurring_actions'],
            ['runMigration', 'site-reviews/queue/migration'],
            ['sendNotification', 'site-reviews/queue/notification'],
            ['writeGoogleFeed', 'site-reviews/queue/google-feed', 10, 2],
        ]);
    }
}
