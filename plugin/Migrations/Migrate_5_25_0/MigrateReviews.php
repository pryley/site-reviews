<?php

namespace GeminiLabs\SiteReviews\Migrations\Migrate_5_25_0;

use GeminiLabs\SiteReviews\Contracts\MigrateContract;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Defaults\RatingDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Install;

class MigrateReviews implements MigrateContract
{
    /**
     * The meta keys of a review before 5.25.0.
     */
    protected const LEGACY_KEYS = [
        '_author',
        '_avatar',
        '_email',
        '_ip_address',
        '_pinned',
        '_rating',
        '_review_type',
        '_terms',
        '_url',
    ];

    public $limit;

    public function __construct()
    {
        $this->limit = 200;
    }

    public function run(): bool
    {
        $this->createDatabaseTable();
        $this->migrateRatings();
        $this->migrateAssignedTo();
        $this->migrateTerms();
        $this->migrateCustom();
        return true;
    }

    /**
     * @return void
     */
    protected function createDatabaseTable()
    {
        glsr(Install::class)->run();
    }

    /**
     * @return array
     */
    protected function filterCustomValues(array $values)
    {
        $filtered = [];
        foreach ($values as $postId => $meta) {
            $custom = Arr::consolidate(maybe_unserialize(Arr::get($meta, '_custom')));
            if (!empty($custom)) {
                $custom = Arr::prefixKeys($custom, '_custom_');
                $filtered[$postId] = array_diff_key($custom, $meta);
            }
        }
        return array_filter($filtered);
    }

    /**
     * @return array
     */
    protected function groupCustomValues(array $values)
    {
        $grouped = [];
        foreach ($values as $result) {
            if (empty($grouped[$result->post_id])) {
                $grouped[$result->post_id] = [];
            }
            $grouped[$result->post_id][$result->meta_key] = $result->meta_value;
        }
        return $grouped;
    }

    /**
     * @return void
     */
    protected function migrateAssignedTo()
    {
        glsr(Database::class)->beginTransaction('assigned_posts');
        $offset = 0;
        while (true) {
            $sql = "
                SELECT r.ID AS rating_id, m.meta_value AS post_id, CAST(IF(p.post_status = 'publish', 1, 0) AS UNSIGNED) AS is_published
                FROM table|ratings AS r
                INNER JOIN table|posts AS p ON (p.ID = r.review_id)
                INNER JOIN table|postmeta AS m ON (m.post_id = r.review_id)
                WHERE m.meta_key = '_assigned_to' AND m.meta_value > 0 
                ORDER BY r.ID
                LIMIT %d, %d
            ";
            $results = glsr(Database::class)->dbGetResults(
                glsr(Query::class)->sql($sql, $offset, $this->limit),
                \ARRAY_A
            );
            if (empty($results)) {
                break;
            }
            glsr(Database::class)->insertBulk('assigned_posts', $results, [
                'rating_id',
                'post_id',
                'is_published',
            ]);
            $offset += $this->limit;
        }
        glsr(Database::class)->finishTransaction('assigned_posts');
    }

    /**
     * @return void
     */
    protected function migrateCustom()
    {
        glsr(Database::class)->beginTransaction('postmeta');
        $offset = 0;
        while (true) {
            $sql = "
                SELECT m1.post_id, m1.meta_key, m1.meta_value
                FROM table|postmeta AS m1
                INNER JOIN table|posts AS p ON (p.ID = m1.post_id)
                LEFT JOIN table|postmeta AS m2 ON (m2.post_id = m1.post_id AND m2.meta_key = m1.meta_key AND m2.meta_id > m1.meta_id)
                WHERE m2.meta_id IS NULL
                AND p.post_type = '%s'
                AND m1.meta_value != '%s'
                AND m1.meta_key = '_custom'
                ORDER BY m1.meta_id
                LIMIT %d, %d
            ";
            $results = glsr(Database::class)->dbGetResults(
                glsr(Query::class)->sql($sql, glsr()->post_type, serialize([]), $offset, $this->limit),
                \OBJECT
            );
            if (empty($results)) {
                break;
            }
            if ($values = $this->prepareCustomValuesForInsert($results)) {
                glsr(Database::class)->insertBulk('postmeta', $values, [
                    'post_id',
                    'meta_key',
                    'meta_value',
                ]);
            }
            $offset += $this->limit;
        }
        glsr(Database::class)->finishTransaction('postmeta');
    }

    /**
     * @return void
     */
    protected function migrateRatings()
    {
        glsr(Database::class)->beginTransaction('ratings');
        $offset = 0;
        $query = glsr(Query::class);
        while (true) {
            $postIdSql = "
                SELECT ID
                FROM table|posts
                WHERE post_type = '%s'
                ORDER BY ID
                LIMIT %d, %d
            ";
            $postIds = glsr(Database::class)->dbGetCol(
                $query->sql($postIdSql, glsr()->post_type, $offset, $this->limit),
            );
            if (empty($postIds)) {
                break;
            }
            $sql = $query->sql("
                SELECT p.ID, m.meta_key AS mk, m.meta_value AS mv, CAST(IF(p.post_status = 'publish', 1, 0) AS UNSIGNED) AS is_approved
                FROM table|posts AS p
                LEFT JOIN table|postmeta AS m ON (m.post_id = p.ID)
                WHERE p.ID IN ({$query->placeholders($postIds, '%d')})
                AND NOT EXISTS (
                    SELECT r.review_id
                    FROM table|ratings AS r
                    WHERE r.review_id = p.ID
                )
            ", ...array_values($postIds));
            $results = glsr(Database::class)->dbGetResults($sql, \OBJECT);
            if ($values = $this->parseRatings($results)) {
                $fields = array_keys(glsr(RatingDefaults::class)->defaults());
                array_push($fields, 'is_approved', 'review_id'); // set in parseRatings()
                glsr(Database::class)->insertBulk('ratings', $values, $fields);
            }
            $offset += $this->limit;
        }
        glsr(Database::class)->finishTransaction('ratings');
    }

    /**
     * @return void
     */
    protected function migrateTerms()
    {
        glsr(Database::class)->beginTransaction('assigned_terms');
        $offset = 0;
        while (true) {
            $sql = "
                SELECT r.ID AS rating_id, tt.term_id AS term_id
                FROM table|ratings AS r
                INNER JOIN table|term_relationships AS tr ON (tr.object_id = r.review_id)
                INNER JOIN table|term_taxonomy AS tt ON (tt.term_taxonomy_id = tr.term_taxonomy_id)
                ORDER BY r.ID
                LIMIT %d, %d
            ";
            $results = glsr(Database::class)->dbGetResults(
                glsr(Query::class)->sql($sql, $offset, $this->limit),
                \ARRAY_A
            );
            if (empty($results)) {
                break;
            }
            glsr(Database::class)->insertBulk('assigned_terms', $results, [
                'rating_id',
                'term_id',
            ]);
            $offset += $this->limit;
        }
        glsr(Database::class)->finishTransaction('assigned_terms');
    }

    /**
     * @return array
     */
    protected function parseRatings(array $results)
    {
        $values = [];
        foreach ($results as $result) {
            $value = maybe_unserialize($result->mv);
            if (is_array($value)) {
                continue;
            }
            if (!isset($values[$result->ID])) {
                $values[$result->ID] = ['is_approved' => (int) $result->is_approved];
            }
            $values[$result->ID][$result->mk] = $value;
        }
        $results = [];
        foreach ($values as $postId => $value) {
            if (empty(array_intersect_key($value, array_flip(static::LEGACY_KEYS)))) {
                continue; // skip a review with none of the old meta
            }
            $meta = Arr::unprefixKeys($value);
            $meta['name'] = Arr::get($meta, 'author');
            $meta['is_pinned'] = Arr::get($meta, 'pinned');
            $meta['type'] = Arr::get($meta, 'review_type', 'local');
            $meta = Arr::removeEmptyValues($meta);
            $meta = glsr(RatingDefaults::class)->restrict($meta);
            $meta['is_approved'] = $value['is_approved'];
            $meta['review_id'] = $postId;
            $results[] = $meta;
        }
        return $results;
    }

    /**
     * @return array
     */
    protected function prepareCustomValuesForInsert(array $results)
    {
        $filtered = $this->filterCustomValues(
            $this->groupCustomValues($results)
        );
        $values = [];
        foreach ($filtered as $postId => $meta) {
            foreach ($meta as $metaKey => $metaValue) {
                $values[] = [
                    'post_id' => $postId,
                    'meta_key' => $metaKey,
                    'meta_value' => $metaValue,
                ];
            }
        }
        return $values;
    }
}
