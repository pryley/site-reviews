<?php

namespace GeminiLabs\SiteReviews\Migrations;

use GeminiLabs\SiteReviews\Contracts\MigrateContract;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Database\Tables\TableAssignedPosts;
use GeminiLabs\SiteReviews\Database\Tables\TableAssignedTerms;
use GeminiLabs\SiteReviews\Database\Tables\TableAssignedUsers;

class Migrate_6_2_1 implements MigrateContract
{
    public function run(): bool
    {
        $this->migrateDatabaseIndexes();
        $this->removeDuplicateCustomFields();
        return true;
    }

    /**
     * Fix the PRIMARY indexes of the assigned tables.
     * The method used in the 6_0_0 migration did not work with MariaDB.
     */
    protected function migrateDatabaseIndexes(): void
    {
        $tables = [
            TableAssignedPosts::class => 'post_id',
            TableAssignedTerms::class => 'term_id',
            TableAssignedUsers::class => 'user_id',
        ];
        foreach ($tables as $table => $columnName) {
            $table = glsr($table);
            if (!glsr(Tables::class)->isInnodb($table->name)) {
                continue;
            }
            $constraints = glsr(Database::class)->dbGetCol("
                SELECT CONSTRAINT_NAME
                FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
                WHERE CONSTRAINT_SCHEMA = '{$table->database}' AND TABLE_NAME = '{$table->tablename}'
            ");
            if (!in_array('PRIMARY', $constraints)) {
                // a foreign key stops the unique index from being dropped
                $table->dropForeignConstraints();
                $uniqueIndex = sprintf('%s%s_rating_id_%s_unique', glsr()->prefix, $table->name, $columnName);
                if (in_array($uniqueIndex, $constraints)) {
                    glsr(Database::class)->dbQuery("
                        ALTER TABLE {$table->tablename} DROP INDEX {$uniqueIndex}
                    ");
                }
                // the primary key replaces the unique index
                glsr(Database::class)->dbQuery("
                    ALTER TABLE {$table->tablename} ADD PRIMARY KEY (rating_id,{$columnName})
                ");
            }
            // also adds the constraints that an older install is missing
            $table->addForeignConstraints();
        }
    }

    /**
     * Remove duplicate custom field values (keeps the last duplicate record).
     */
    protected function removeDuplicateCustomFields(): void
    {
        if (glsr(Tables::class)->isSqlite()) { // the SQLite plugin can't run the joined DELETE
            $table = glsr(Tables::class)->table('postmeta');
            $sql = glsr(Query::class)->sql("
                DELETE FROM %i
                WHERE meta_key LIKE '_custom_%%'
                AND EXISTS (
                    SELECT 1
                    FROM table|posts AS p
                    WHERE p.ID = %i.post_id AND p.post_type = %s
                )
                AND meta_id NOT IN (
                    SELECT *
                    FROM (
                        SELECT MAX(meta_id)
                        FROM table|postmeta
                        WHERE meta_key LIKE '_custom_%%'
                        GROUP BY post_id, meta_key
                    ) AS x
                )
            ", $table, $table, glsr()->post_type);
        } else {
            $sql = glsr(Query::class)->sql("
                DELETE pm
                FROM table|postmeta AS pm
                INNER JOIN table|posts AS p ON (p.ID = pm.post_id)
                WHERE p.post_type = %s
                AND pm.meta_key LIKE '_custom_%%'
                AND pm.meta_id NOT IN (
                    SELECT *
                    FROM (
                        SELECT MAX(meta_id)
                        FROM table|postmeta
                        WHERE meta_key LIKE '_custom_%%'
                        GROUP BY post_id, meta_key
                    ) AS x
                )
            ", glsr()->post_type);
        }
        glsr(Database::class)->dbQuery($sql);
    }
}
