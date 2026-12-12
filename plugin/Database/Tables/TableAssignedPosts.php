<?php

namespace GeminiLabs\SiteReviews\Database\Tables;

use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\Tables;

class TableAssignedPosts extends AbstractTable
{
    public string $name = 'assigned_posts';

    public function addForeignConstraints(): void
    {
        $this->addForeignConstraint('rating_id', $this->table('ratings'), 'ID');
        $this->addForeignConstraint('post_id', $this->table('posts'), 'ID');
    }

    public function dropForeignConstraints(): void
    {
        $this->dropForeignConstraint('rating_id', $this->table('ratings'));
        $this->dropForeignConstraint('post_id', $this->table('posts'));
    }

    public function removeInvalidRows(): void
    {
        glsr(Database::class)->dbSafeQuery(
            glsr(Query::class)->sql("
                DELETE t
                FROM %i AS t
                LEFT JOIN table|ratings AS r ON (r.ID = t.rating_id)
                LEFT JOIN table|posts AS p ON (p.ID = t.post_id)
                WHERE (r.ID IS NULL OR p.ID IS NULL)
            ", $this->tablename)
        );
    }

    public function structure(): string
    {
        return glsr(Query::class)->sql("
            CREATE TABLE %i (
                rating_id bigint(20) unsigned NOT NULL,
                post_id bigint(20) unsigned NOT NULL,
                is_published tinyint(1) NOT NULL DEFAULT '1',
                PRIMARY KEY  (rating_id,post_id)
            ) ENGINE=InnoDB {$this->db->get_charset_collate()};
        ", $this->tablename);
    }
}
