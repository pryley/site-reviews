<?php

namespace GeminiLabs\SiteReviews\Migrations;

use GeminiLabs\SiteReviews\Contracts\MigrateContract;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Helpers\Url;
use GeminiLabs\SiteReviews\Licensing\LicenseServer;
use GeminiLabs\SiteReviews\Licensing\Verdict;
use GeminiLabs\SiteReviews\Modules\Console;

class Migrate_9_0_0 implements MigrateContract
{
    public function run(): bool
    {
        $this->deleteApiIndex();
        $this->deleteLastAnswers();
        $this->moveConsoleOffDebugLevel();
        $isMigrated = $this->migrateDatabaseSchema();
        return $this->activateLicensesForMappedSite() && $isMigrated;
    }

    public function activateLicensesForMappedSite(): bool
    {
        $server = glsr(LicenseServer::class);
        if ($server->activationUrl() === Url::home()) {
            return true;
        }
        $licenses = array_filter(Arr::consolidate(glsr_get_option('licenses')));
        foreach ($licenses as $addonId => $license) {
            // Ask now: a cached answer is from before the URL changed.
            $check = $server->check((string) $addonId, $license, true);
            if (!$check->isReachable()) {
                return false; // no answer so run again next time
            }
            if (Verdict::Inactive === $check->verdict) {
                $server->activate((string) $addonId, $license);
            }
        }
        return true;
    }

    /**
     * Delete the list of every cached API response that 8.2.0 to 8.3.x kept in a site option.
     */
    public function deleteApiIndex(): void
    {
        delete_site_option(glsr()->prefix.'api_transients');
    }

    /**
     * Delete the autoloaded option 8.3.6 and 8.3.7 kept per addon for the last answer of the licence server.
     */
    public function deleteLastAnswers(): void
    {
        global $wpdb;
        $options = $wpdb->get_col($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like(glsr()->prefix.'license_answer_').'%'
        ));
        foreach ($options as $option) {
            delete_option($option); // through the options cache, which a raw delete leaves stale
        }
    }

    /**
     * Widen the avatar column of the ratings table to the width of the url column.
     */
    public function migrateDatabaseSchema(): bool
    {
        $column = Arr::consolidate(glsr(Database::class)->dbGetRow(
            glsr(Query::class)->sql("SHOW COLUMNS FROM table|ratings LIKE 'avatar'"), 'ARRAY_A'
        ));
        $isNarrow = 'varchar(200)' === Arr::get($column, 'Type');
        if ($isNarrow && !glsr(Tables::class)->isSqlite()) { // SQLite doesn't enforce a width
            $sql = glsr(Query::class)->sql("ALTER TABLE table|ratings MODIFY avatar varchar(250) DEFAULT NULL");
            if (false === glsr(Database::class)->dbQuery($sql)) {
                glsr_log()->error('The ratings table could not be altered, the [avatar] column was not widened.');
                return false;
            }
        }
        update_option(glsr()->prefix.'db_version', '1.6');
        return true;
    }

    /**
     * Move a Console saved at "Level 0: Debugging" to "Level 1: Informational".
     */
    public function moveConsoleOffDebugLevel(): void
    {
        $level = get_option(Console::LOG_LEVEL_KEY);
        if (false !== $level && Console::DEBUG === Cast::toInt($level)) {
            update_option(Console::LOG_LEVEL_KEY, Console::INFO);
        }
    }
}
