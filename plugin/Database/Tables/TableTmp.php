<?php

namespace GeminiLabs\SiteReviews\Database\Tables;

use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\Tables;

class TableTmp extends AbstractTable
{
    public string $name = 'tmp';

    public function addForeignConstraints(): void
    {
    }

    public function dropForeignConstraints(): void
    {
    }

    public function removeInvalidRows(): void
    {
    }

    public function structure(): string
    {
        return glsr(Query::class)->sql("
            CREATE TABLE %i (
                ID bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                type varchar(20) NOT NULL,
                data longtext NOT NULL,
                PRIMARY KEY  (ID),
                KEY type (type)
            ) ENGINE=InnoDB {$this->db->get_charset_collate()};
        ", $this->tablename);
    }
}
