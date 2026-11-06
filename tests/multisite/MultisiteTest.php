<?php

use GeminiLabs\SiteReviews\Controllers\Api\Version1\RestReviewController;
use GeminiLabs\SiteReviews\Controllers\MainController;
use GeminiLabs\SiteReviews\Controllers\NetworkController;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Database\Tables\TableRatings;
use GeminiLabs\SiteReviews\Helpers\Url;
use GeminiLabs\SiteReviews\Install;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\SettingsCopier;
use GeminiLabs\SiteReviews\Licensing\LicenseServer;
use GeminiLabs\SiteReviews\Migrations\Migrate_9_0_0;

/*
 * The is_multisite() branches, exercised on a real network (see bootstrap.php).
 * These tests share one environment with no transactions: each one restores
 * whatever it breaks, and the file reads top to bottom as install → inspect →
 * deactivate → drop → reinstall.
 */

function siteIds(): array
{
    return array_map('intval', get_sites(['count' => false, 'fields' => 'ids', 'orderby' => 'ids', 'order' => 'ASC']));
}

function secondSiteId(): int
{
    return max(siteIds());
}

test('a network activation installs on every site', function () {
    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        delete_option(glsr()->prefix.'db_version');
        restore_current_blog();
    }

    glsr(Install::class)->run(); // network-activated: the per-site loop

    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        expect(glsr(Tables::class)->tablesExist())->toBeTrue()
            ->and(get_option(glsr()->prefix.'db_version'))->not->toBeEmpty();
        restore_current_blog();
    }
});

test('the foreign constraint names carry the blog id on a subsite', function () {
    expect(glsr(TableRatings::class)->foreignConstraint('review_id'))
        ->not->toContain('_'.secondSiteId());

    switch_to_blog(secondSiteId());
    try {
        expect(glsr(TableRatings::class)->foreignConstraint('review_id'))
            ->toEndWith('_'.secondSiteId());
    } finally {
        restore_current_blog();
    }
});

test('the network loops reach every site, not the first 100', function () {
    // get_sites() applies LIMIT 100 unless number is 0 (WP_Site_Query::get_site_ids()).
    // Install::sites() feeds network activation, deactivation and the table drops.
    $numbers = [];
    $capture = function ($sites, $query) use (&$numbers) {
        $numbers[] = $query->query_vars['number'];
        return $sites;
    };
    add_filter('sites_pre_query', $capture, 10, 2);
    try {
        glsr(Install::class)->sites();
    } finally {
        remove_filter('sites_pre_query', $capture, 10);
    }

    expect($numbers)->toBe([0]);
});

test('a new site gets the plugin installed on arrival', function () {
    switch_to_blog(secondSiteId());
    delete_option(glsr()->prefix.'db_version');
    restore_current_blog();

    glsr(MainController::class)->installOnNewSite(get_site(secondSiteId()));

    switch_to_blog(secondSiteId());
    try {
        expect(get_option(glsr()->prefix.'db_version'))->not->toBeEmpty();
    } finally {
        restore_current_blog();
    }
});

test('deleting a site drops its tables, the plugin\'s and its own', function () {
    // wp_delete_site() fires wp_uninitialize_site, and core's callback at priority 10 drops
    // the site's tables in the order wpmu_drop_tables returns them. A foreign key that still
    // points at a table makes MySQL refuse that DROP, and core ignores the failure. Until
    // 8.3.3 every deleted site left wp_N_glsr_ratings and wp_N_posts behind.
    global $wpdb;
    $siteId = wp_insert_site(['domain' => get_network()->domain, 'path' => '/deleted-site/']);
    expect($siteId)->toBeInt();
    $prefix = $wpdb->get_blog_prefix($siteId);
    $leftovers = fn () => $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($prefix).'%'));
    try {
        glsr(Install::class)->runOnSite($siteId); // tables and constraints, whether or not network-active
        switch_to_blog($siteId);
        wp_upload_dir(); // a real site has an uploads directory for core to delete
        restore_current_blog();
        $constraints = (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = %s AND TABLE_NAME LIKE %s',
            DB_NAME,
            $wpdb->esc_like($prefix.glsr()->prefix).'%'
        ));
        expect($constraints)->toBeGreaterThan(0); // otherwise the drop order would not matter

        wp_delete_site($siteId);

        expect($leftovers())->toBe([]);
    } finally {
        if (get_site($siteId)) {
            wp_delete_site($siteId);
        }
        $wpdb->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($leftovers() as $table) {
            $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
        }
        $wpdb->query('SET FOREIGN_KEY_CHECKS = 1');
    }
});

test('the 5.25 database repair visits every site on a network', function () {
    // repairDatabase() branches on is_plugin_active_for_network() and reinstalls per site —
    // the loop the main suite structurally cannot reach. The migration is an idempotent
    // repair, so the network is left as found.
    $migration = glsr(\GeminiLabs\SiteReviews\Migrations\Migrate_5_25_0\MigrateDatabase::class);

    expect($migration->run())->toBeTrue();

    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        expect(glsr(Tables::class)->tablesExist())->toBeTrue();
        restore_current_blog();
    }
});

test('a network deactivation cleans every site', function () {
    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        update_option(glsr()->prefix.'activated', true);
        restore_current_blog();
    }

    glsr(Install::class)->deactivate(true);

    try {
        foreach (siteIds() as $siteId) {
            switch_to_blog($siteId);
            expect(get_option(glsr()->prefix.'activated'))->toBeFalse();
            restore_current_blog();
        }
    } finally {
        // deactivate() dropped the foreign constraints on every site; put them back
        foreach (siteIds() as $siteId) {
            switch_to_blog($siteId);
            glsr(Tables::class)->addForeignConstraints();
            restore_current_blog();
        }
    }
});

test('an uninstall drops the tables of every site, and an install rebuilds them', function () {
    // constraints first, as uninstall.php does — the ratings table is the FK
    // parent and refuses to drop while the assignment tables still point at it
    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        glsr(Tables::class)->dropForeignConstraints();
        restore_current_blog();
    }

    global $wpdb;
    try {
        glsr(Install::class)->dropTables(true);

        // tablesExist() is false when one table is gone, so each table is checked.
        // A refused DROP only prints a database error.
        foreach (siteIds() as $siteId) {
            switch_to_blog($siteId);
            foreach (glsr(Tables::class)->tables() as $table) {
                $tablename = glsr($table)->tablename;
                $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($tablename)));
                expect($found)->toBeNull("{$tablename} was not dropped");
            }
            restore_current_blog();
        }
    } finally {
        // the tests after this one need the tables, also when an assertion above fails
        while (ms_is_switched()) {
            restore_current_blog();
        }
        glsr(Install::class)->run(); // leave the network as we found it
    }

    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        expect(glsr(Tables::class)->tablesExist())->toBeTrue();
        restore_current_blog();
    }
});

test('an uninstall that deletes all data drops every table the plugin created', function () {
    // uninstall.php runs with the plugin NOT loaded, so it names the tables itself instead of
    // asking Tables::tables(). It also runs its loop over every site as soon as it is
    // included, so only its function definitions are evaluated here, and the real function
    // runs against one throwaway site. Until 8.3.3 it left glsr_stats and glsr_tmp behind.
    global $wpdb;
    if (!function_exists('glsr_uninstall_all_delete_tables')) {
        $source = file_get_contents(glsr()->path('uninstall.php'));
        $source = substr($source, 0, strpos($source, 'if (!is_multisite())'));
        eval(str_replace(['<?php', "defined('WP_UNINSTALL_PLUGIN') || exit;"], '', $source));
    }
    $siteId = wp_insert_site(['domain' => get_network()->domain, 'path' => '/uninstalled-site/']);
    try {
        glsr(Install::class)->runOnSite($siteId);
        switch_to_blog($siteId);
        wp_upload_dir(); // a real site has an uploads directory for core to delete
        glsr(Tables::class)->dropForeignConstraints(); // deactivation runs before an uninstall

        glsr_uninstall_all_delete_tables();

        expect($wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix.glsr()->prefix).'%')))
            ->toBe([]);
    } finally {
        restore_current_blog();
        wp_delete_site($siteId);
    }
});

test('the network admin bar links each of your sites to its reviews', function () {
    require_once ABSPATH.WPINC.'/class-wp-admin-bar.php';

    // logged out: nothing is added
    wp_set_current_user(0);
    $bar = new WP_Admin_Bar();
    $bar->initialize();
    glsr(NetworkController::class)->extendAdminBar($bar);
    expect($bar->get_nodes())->toBeEmpty();

    // a user with no sites and no network rights: nothing is added
    $userId = wp_insert_user(['user_login' => 'no-sites-'.wp_rand(), 'user_pass' => wp_generate_password()]);
    remove_user_from_blog($userId); // wp_insert_user memberships them on the current site
    wp_set_current_user($userId);
    $bar = new WP_Admin_Bar();
    $bar->initialize();
    glsr(NetworkController::class)->extendAdminBar($bar);
    expect($bar->get_nodes())->toBeEmpty();

    // the super admin: a Manage Reviews node per site, and the visit-site node
    // is moved after ours rather than lost
    wp_set_current_user(1);
    $bar = new WP_Admin_Bar();
    $bar->initialize();
    $blogIds = array_keys((array) $bar->user->blogs);
    expect($blogIds)->not->toBeEmpty();
    $firstBlog = $blogIds[0];
    $bar->add_node(['id' => "blog-{$firstBlog}-v", 'title' => 'Visit Site', 'parent' => "blog-{$firstBlog}"]);

    glsr(NetworkController::class)->extendAdminBar($bar);

    expect($bar->get_node("blog-{$firstBlog}-site-reviews"))->not->toBeNull()
        ->and($bar->get_node("blog-{$firstBlog}-v"))->not->toBeNull();

    wp_delete_user($userId);
});

test('deleting a review over rest without force is refused, because this network empties trash immediately', function () {
    // EMPTY_TRASH_DAYS is 0 in this environment's wp-config (tests/multisite/.wp-env.json):
    // WordPress only defines it if nobody else has, and the main suite's WordPress
    // answers 30 — which is why this branch lives in this suite.
    wp_set_current_user(1);
    $review = glsr_create_review(['rating' => 5, 'title' => 'To be deleted']);
    expect($review)->not->toBeFalse();

    $request = new WP_REST_Request('DELETE');
    $request->set_param('id', $review->ID);
    $request->set_param('force', false);

    $result = glsr(RestReviewController::class)->delete_item($request);

    expect($result)->toBeInstanceOf(WP_Error::class)
        ->and($result->get_error_code())->toBe('rest_trash_not_supported');

    wp_delete_post($review->ID, true); // leave nothing behind
});

test('an addon network deactivation cleans every site', function () {
    // the plain-addon fixture (autoloaded from tests/pest/fixtures) stands in for
    // any real addon: onDeactivation(true) must clean the option on every site
    $controller = glsr(\GeminiLabs\SiteReviews\PlainAddon\Controller::class);
    $option = glsr()->prefix.'activated_'.$controller->app()->id;
    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        update_option($option, true);
        restore_current_blog();
    }

    $controller->onDeactivation(true);

    foreach (siteIds() as $siteId) {
        switch_to_blog($siteId);
        expect(get_option($option))->toBeFalse();
        restore_current_blog();
    }
});

test('a settings save is copied only to the sites the user manages', function () {
    if (!trait_exists(\Inpsyde\MultilingualPress\Framework\SwitchSiteTrait::class)) {
        require_once __DIR__.'/fixtures/SwitchSiteTrait.php';
    }
    $key = OptionManager::databaseKey();
    $remoteSiteId = secondSiteId();
    $original = get_blog_option($remoteSiteId, $key);
    $marker = fn () => get_blog_option($remoteSiteId, $key)['settings']['general']['probe'] ?? '';
    $settings = ['settings' => ['general' => ['probe' => 'copied']]];
    $userId = wp_insert_user(['user_login' => 'settings-admin-'.wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'administrator']);
    update_blog_option($remoteSiteId, $key, ['settings' => ['general' => ['probe' => '']]]);
    try {
        wp_set_current_user($userId); // an administrator of the first site only
        (new SettingsCopier(1))->sync($settings);
        expect($marker())->toBe('');

        grant_super_admin($userId);
        (new SettingsCopier(1))->sync($settings);
        expect($marker())->toBe('copied');
    } finally {
        revoke_super_admin($userId);
        wp_set_current_user(0);
        wpmu_delete_user($userId);
        if (false === $original) {
            delete_blog_option($remoteSiteId, $key);
        } else {
            update_blog_option($remoteSiteId, $key, $original);
        }
    }
});

test('the licence URL is the network\'s under its domain and the site\'s own on a mapped domain', function () {
    // One seat per network under its domain; a site on another domain is a seat of its own.
    switch_to_blog(secondSiteId()); // a subdirectory site: localhost:8892/second/
    try {
        expect(glsr(LicenseServer::class)->activationUrl())->toBe(Url::home());
    } finally {
        restore_current_blog();
    }

    $mapped = wp_insert_site(['domain' => 'shop-other.com', 'path' => '/']);
    expect($mapped)->toBeInt();
    switch_to_blog($mapped);
    try {
        wp_upload_dir(); // a real site has an uploads directory for core to delete
        expect(glsr(LicenseServer::class)->activationUrl())->toBe(trailingslashit(home_url()))
            ->and(glsr(LicenseServer::class)->activationUrl())->not->toBe(Url::home())
            ->and(glsr(LicenseServer::class)->activationUrl())->toContain('shop-other.com');
    } finally {
        restore_current_blog();
        wp_delete_site($mapped);
    }
});

test('the 9.0 migration activates a mapped site\'s saved keys for the URL it now sends', function () {
    // Before 9.0 every site sent the network's URL, so a mapped site's key was activated for that.
    $mapped = wp_insert_site(['domain' => 'shop-other.com', 'path' => '/']);
    expect($mapped)->toBeInt();
    switch_to_blog($mapped);
    $asked = [];
    $server = function ($pre, $args) use (&$asked) {
        $asked[] = [$args['body']['edd_action'], $args['body']['url']];
        $license = 'activate_license' === $args['body']['edd_action'] ? 'valid' : 'site_inactive';
        return [
            'body' => (string) wp_json_encode(['success' => true, 'license' => $license, 'license_limit' => 0, 'activations_left' => 'unlimited']),
            'cookies' => [],
            'filename' => null,
            'headers' => [],
            'http_response' => null,
            'response' => ['code' => 200, 'message' => 'OK'],
        ];
    };
    add_filter('pre_http_request', $server, 10, 2);
    try {
        wp_upload_dir(); // a real site has an uploads directory for core to delete
        glsr(GeminiLabs\SiteReviews\Database\OptionManager::class)->set('settings.licenses.site-reviews-images', 'a-saved-key');

        expect((new Migrate_9_0_0())->run())->toBeTrue()
            ->and($asked)->toBe([
                ['check_license', 'http://shop-other.com/'],
                ['activate_license', 'http://shop-other.com/'],
            ])
            ->and(glsr_get_option('licenses.site-reviews-images'))->toBe('a-saved-key');
    } finally {
        remove_filter('pre_http_request', $server, 10);
        restore_current_blog();
        wp_delete_site($mapped);
    }
});
