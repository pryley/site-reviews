<?php

namespace GeminiLabs\SiteReviews\Hooks;

use GeminiLabs\SiteReviews\Controllers\MainController;

class MainHooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(MainController::class, [
            ['dropSiteForeignConstraints', 'wp_uninitialize_site', 5], // run before core drops the tables
            ['filterDropTables', 'wpmu_drop_tables', 999], // run last
            ['installOnNewSite', 'wp_initialize_site', 999], // run last
            ['logOnce', 'admin_footer'],
            ['logOnce', 'wp_footer'],
            ['onInit', 'init', 5], // run after possible init:1 migration
            ['onMigrationEnd', 'site-reviews/migration/end'],
            ['parseAssignedPostTypesInQuery', 'parse_query'],
            ['registerAddons', 'plugins_loaded', -50], // Ensure this is loaded before any deferred hooks
            ['registerLanguages', 'after_setup_theme'],
            ['registerIcons', 'init'],
            ['registerPostMeta', 'init'],
            ['registerPostType', 'init'],
            ['registerReviewTypes', 'init', 5],
            ['registerShortcodes', 'init'],
            ['registerTaxonomy', 'init'],
            ['registerUserMeta', 'init'],
            ['registerWidgets', 'widgets_init'],
        ]);
    }
}
