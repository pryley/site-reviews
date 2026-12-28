<?php

namespace GeminiLabs\SiteReviews\Migrations;

use GeminiLabs\SiteReviews\Contracts\MigrateContract;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Cache;
use GeminiLabs\SiteReviews\Database\CountManager;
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
        $this->deleteImportFile();
        $this->deleteLastAnswers();
        $this->moveConsoleOffDebugLevel();
        $this->repairAssignedTerms();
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
            $check = $server->check((string) $addonId, $license, true); // skip the cached answer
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
     * Delete the CSV file an import of an earlier version left in the temp folder.
     */
    public function deleteImportFile(): void
    {
        $file = wp_get_upload_dir()['basedir'].'/'.glsr()->id.'/temp/import.csv';
        if (is_file($file)) {
            unlink($file);
        }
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
            delete_option($option); // delete_option() also clears the options cache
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

    /**
     * Make the assigned categories of each review match its categories in WordPress.
     */
    public function repairAssignedTerms(): void
    {
        $reviewIds = Arr::uniqueInt(array_merge(
            $this->removeInvalidAssignedTerms(),
            $this->restoreMissingAssignedTerms()
        ));
        if (empty($reviewIds)) {
            return;
        }
        foreach ($reviewIds as $reviewId) {
            glsr(Cache::class)->delete($reviewId, 'reviews');
        }
        glsr(CountManager::class)->recalculate();
    }

    /**
     * @return int[] The IDs of the reviews that changed
     */
    protected function removeInvalidAssignedTerms(): array
    {
        $sql = glsr(Query::class)->sql("
            SELECT att.rating_id, att.term_id, r.review_id
            FROM table|assigned_terms AS att
            INNER JOIN table|ratings AS r ON (r.ID = att.rating_id)
            LEFT JOIN table|term_taxonomy AS tt ON (tt.term_id = att.term_id AND tt.taxonomy = %s)
            LEFT JOIN table|term_relationships AS tr ON (tr.object_id = r.review_id AND tr.term_taxonomy_id = tt.term_taxonomy_id)
            WHERE tr.object_id IS NULL
        ", glsr()->taxonomy);
        $rows = Arr::consolidate(glsr(Database::class)->dbGetResults($sql, \ARRAY_A));
        foreach ($rows as $row) {
            glsr(Database::class)->delete('assigned_terms', [
                'rating_id' => $row['rating_id'],
                'term_id' => $row['term_id'],
            ]);
        }
        return array_column($rows, 'review_id');
    }

    /**
     * @return int[] The IDs of the reviews that changed
     */
    protected function restoreMissingAssignedTerms(): array
    {
        $sql = glsr(Query::class)->sql("
            SELECT r.ID AS rating_id, tt.term_id, r.review_id
            FROM table|ratings AS r
            INNER JOIN table|term_relationships AS tr ON (tr.object_id = r.review_id)
            INNER JOIN table|term_taxonomy AS tt ON (tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s)
            LEFT JOIN table|assigned_terms AS att ON (att.rating_id = r.ID AND att.term_id = tt.term_id)
            WHERE att.rating_id IS NULL
        ", glsr()->taxonomy);
        $rows = Arr::consolidate(glsr(Database::class)->dbGetResults($sql, \ARRAY_A));
        foreach (array_chunk($rows, 500) as $chunk) {
            glsr(Database::class)->insertBulk('assigned_terms', $chunk, ['rating_id', 'term_id']);
        }
        return array_column($rows, 'review_id');
    }
}
