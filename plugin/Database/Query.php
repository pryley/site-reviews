<?php

namespace GeminiLabs\SiteReviews\Database;

use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Concerns\Sql;
use GeminiLabs\SiteReviews\Defaults\ReviewsDefaults;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Modules\Rating;
use GeminiLabs\SiteReviews\Review;

/**
 * @property array $args
 * @property \wpdb $db
 */
class Query
{
    use Sql;

    public function __construct()
    {
        global $wpdb;
        $this->db = $wpdb;
    }

    public function export(array $args = []): array
    {
        $this->setArgs($args);
        return glsr(Database::class)->dbGetResults($this->queryExport(), \ARRAY_A);
    }

    public function hasRevisions(int $postId): bool
    {
        return (int) glsr(Database::class)->dbGetVar($this->queryHasRevisions($postId)) > 0;
    }

    public function import(array $args = []): array
    {
        $this->setArgs($args);
        return glsr(Database::class)->dbGetResults($this->queryImport(), \ARRAY_A);
    }

    public function ratings(array $args = []): array
    {
        $this->setArgs($args, ['orderby']); // unset orderby
        $results = glsr(Database::class)->dbGetResults($this->queryRatings(), \ARRAY_A);
        return $this->normalizeRatings($results);
    }

    public function ratingsFor(string $metaType, array $args = []): array
    {
        $method = Helper::buildMethodName('queryRatingsFor', $metaType);
        if (!method_exists($this, $method)) {
            return [];
        }
        $this->setArgs($args, ['orderby']); // unset orderby
        $results = glsr(Database::class)->dbGetResults($this->$method(), \ARRAY_A);
        return $this->normalizeRatingsByAssignedId($results);
    }

    public function review(int $postId, bool $bypassCache = false): Review
    {
        $reviewId = Cast::toInt($postId);
        $review = Helper::ifTrue($bypassCache, null,
            fn () => glsr(Cache::class)->get($reviewId, 'reviews')
        );
        if (!$review instanceof Review) {
            $result = $reviewId > 0
                ? glsr(Database::class)->dbGetRow($this->queryReviews($reviewId), \ARRAY_A)
                : [];
            $review = new Review($result);
            glsr()->action('get/review', $review, $reviewId);
            if ($review->isValid()) {
                glsr(Cache::class)->store($review->ID, 'reviews', $review);
            }
        }
        return $review;
    }

    public function reviewIds(array $args = []): array
    {
        $this->setArgs($args);
        $postIds = glsr(Database::class)->dbGetCol($this->queryReviewIds());
        return array_map('intval', $postIds);
    }

    public function reviews(array $args = [], array $postIds = []): array
    {
        if (!empty($postIds)) {
            $this->setArgs($args);
            $reviewIds = Arr::uniqueInt(Cast::toArray($postIds));
        } else {
            // MariaDB doesn't support LIMIT in subqueries
            // https://mariadb.com/kb/en/subquery-limitations/
            $reviewIds = $this->reviewIds($args);
        }
        $reviewIds = implode(',', $reviewIds);
        if (empty($reviewIds)) {
            return [];
        }
        $reviews = glsr(Database::class)->dbGetResults($this->queryReviews($reviewIds), \ARRAY_A);
        foreach ($reviews as &$review) {
            $review = new Review($review);
            glsr()->action('get/review', $review, $review->ID);
            glsr(Cache::class)->store($review->ID, 'reviews', $review);
        }
        return $reviews;
    }

    /**
     * The reviews with an email address, one page at a time.
     *
     * @return Review[]
     */
    public function reviewsByEmail(string $email, int $perPage, int $page): array
    {
        $sql = $this->sql("
            SELECT r.review_id
            FROM table|ratings AS r
            INNER JOIN table|posts AS p ON (p.ID = r.review_id)
            WHERE r.email = %s AND p.post_type = %s
            ORDER BY r.review_id ASC
            LIMIT %d OFFSET %d
        ", $email, glsr()->post_type, $perPage, ($page - 1) * $perPage);
        $reviewIds = glsr(Database::class)->dbGetCol($sql);
        return empty($reviewIds) ? [] : $this->reviews(['order' => 'asc', 'orderby' => 'id'], $reviewIds);
    }

    public function revisionIds(int $postId): array
    {
        return glsr(Database::class)->dbGetCol($this->queryRevisionIds($postId));
    }

    public function setArgs(array $args = [], array $unset = []): void
    {
        $args = glsr(ReviewsDefaults::class)->restrict($args);
        foreach ($unset as $key) {
            $args[$key] = '';
        }
        $this->args = $args;
    }

    /**
     * The term IDs of term taxonomy IDs.
     *
     * @param int[] $termTaxonomyIds
     *
     * @return int[]
     */
    public function termIds(array $termTaxonomyIds): array
    {
        $termTaxonomyIds = Arr::uniqueInt($termTaxonomyIds);
        if (empty($termTaxonomyIds)) {
            return []; // IN () is a syntax error
        }
        $termIds = glsr(Database::class)->dbGetCol($this->sql("
            SELECT tt.term_id
            FROM table|term_taxonomy AS tt
            WHERE tt.taxonomy = %s
            AND tt.term_taxonomy_id IN ({$this->placeholders($termTaxonomyIds, '%d')})
        ", glsr()->taxonomy, ...$termTaxonomyIds));
        return Arr::uniqueInt($termIds);
    }

    /**
     * The number of term meta rows with a key among the review categories.
     */
    public function termMetaCount(string $metaKey): int
    {
        $sql = $this->sql("
            SELECT COUNT(*)
            FROM table|termmeta AS tm
            INNER JOIN table|term_taxonomy AS tt ON (tt.term_id = tm.term_id)
            WHERE tt.taxonomy = %s
            AND meta_key = %s
        ", glsr()->taxonomy, $metaKey);
        return (int) glsr(Database::class)->dbGetVar($sql);
    }

    public function totalReviews(array $args = [], array $reviews = []): int
    {
        $this->setArgs($args, ['orderby']); // unset orderby
        if (empty($this->sqlLimit()) && !empty($reviews)) {
            return count($reviews);
        }
        return (int) glsr(Database::class)->dbGetVar($this->queryTotalReviews());
    }

    protected function normalizeRatings(array $ratings = []): array
    {
        $normalized = [];
        foreach ($ratings as $result) {
            $count = $result['count'] ?? 0;
            $rating = $result['rating'] ?? 0;
            $type = $result['type'] ?? 'local';
            if (!array_key_exists($type, $normalized)) {
                $normalized[$type] = glsr(Rating::class)->emptyArray();
            }
            if (array_key_exists($rating, $normalized[$type])) {
                $normalized[$type][$rating] = $count;
            }
        }
        return $normalized;
    }

    protected function normalizeRatingsByAssignedId(array $ratings = []): array
    {
        $normalized = [];
        foreach ($ratings as $result) {
            $id = $result['ID'];
            unset($result['ID']);
            if (!array_key_exists($id, $normalized)) {
                $normalized[$id] = [];
            }
            $normalized[$id][] = $result;
        }
        return array_map([$this, 'normalizeRatings'], $normalized);
    }

    protected function queryExport(): string
    {
        return $this->sql("
            SELECT r.*,
                GROUP_CONCAT(DISTINCT apt.post_id) AS post_ids,
                GROUP_CONCAT(DISTINCT aut.user_id) AS user_ids
            FROM table|ratings AS r
            {$this->join('assigned_posts', 'LEFT JOIN')}
            {$this->join('assigned_users', 'LEFT JOIN')}
            GROUP BY r.ID
            ORDER BY r.ID
            {$this->sqlLimit()}
            {$this->sqlOffset()}
        ");
    }

    protected function queryHasRevisions(int $reviewId): string
    {
        // only count the revisions that were applied
        $sql = "
            SELECT COUNT(*)
            FROM table|posts
            WHERE post_type = 'revision' AND post_status = 'inherit' AND post_parent = %d
        ";
        return $this->sql($sql, $reviewId);
    }

    protected function queryImport(): string
    {
        return $this->sql("
            SELECT m.post_id, m.meta_value
            FROM table|postmeta AS m
            INNER JOIN table|posts AS p ON (p.ID = m.post_id)
            WHERE 1=1
            AND p.post_type = %s AND m.meta_key = %s
            ORDER BY m.meta_id
            {$this->sqlLimit()}
            {$this->sqlOffset()}
        ", glsr()->post_type, glsr()->export_key);
    }

    protected function queryRatings(): string
    {
        return $this->sql("
            SELECT {$this->ratingColumn()} AS rating, r.type, COUNT(DISTINCT r.ID) AS count
            FROM table|ratings AS r
            {$this->sqlJoin()}
            {$this->sqlWhere()}
            GROUP BY r.type, {$this->ratingColumn()}
        ");
    }

    public function queryRatingsForPostmeta(): string
    {
        return $this->sql("
            SELECT apt.post_id AS ID, {$this->ratingColumn()} AS rating, r.type, COUNT(DISTINCT r.ID) AS count
            FROM table|ratings AS r
            {$this->sqlJoin(['assigned_posts'])}
            WHERE 1=1
            {$this->clauseAndStatus()}
            {$this->clauseAndType()}
            GROUP BY r.type, {$this->ratingColumn()}, apt.post_id
        ");
    }

    protected function queryRatingsForTermmeta(): string
    {
        return $this->sql("
            SELECT att.term_id AS ID, {$this->ratingColumn()} AS rating, r.type, COUNT(DISTINCT r.ID) AS count
            FROM table|ratings AS r
            {$this->sqlJoin(['assigned_terms'])}
            WHERE 1=1
            {$this->clauseAndStatus()}
            {$this->clauseAndType()}
            GROUP BY r.type, {$this->ratingColumn()}, att.term_id
        ");
    }

    protected function queryRatingsForUsermeta(): string
    {
        return $this->sql("
            SELECT aut.user_id AS ID, {$this->ratingColumn()} AS rating, r.type, COUNT(DISTINCT r.ID) AS count
            FROM table|ratings AS r
            {$this->sqlJoin(['assigned_users'])}
            WHERE 1=1
            {$this->clauseAndStatus()}
            {$this->clauseAndType()}
            GROUP BY r.type, {$this->ratingColumn()}, aut.user_id
        ");
    }

    protected function queryReviewIds(): string
    {
        return $this->sql("
            SELECT r.review_id
            FROM table|ratings AS r
            {$this->sqlJoin()}
            {$this->sqlWhere()}
            GROUP BY r.review_id
            {$this->sqlOrderBy()}
            {$this->sqlLimit()}
            {$this->sqlOffset()}
        ");
    }

    /**
     * @param int|string $reviewIds
     */
    protected function queryReviews($reviewIds): string
    {
        $orderBy = !empty($this->args['order']) ? $this->sqlOrderBy() : '';
        $postType = glsr()->post_type;
        $reviewIds = implode(',', wp_parse_id_list($reviewIds)); // sanitize the IDs for the unprepared statement
        // @phpstan-ignore siteReviews.querySql (addons filter this statement as text and read its IDs, so it takes no arguments)
        return $this->sql("
            SELECT
                r.*,
                p.post_author AS author_id,
                p.post_date AS date,
                p.post_date_gmt AS date_gmt,
                p.post_content AS content,
                p.post_title AS title,
                p.post_status AS status,
                GROUP_CONCAT(DISTINCT apt.post_id) AS post_ids,
                GROUP_CONCAT(DISTINCT att.term_id) AS term_ids,
                GROUP_CONCAT(DISTINCT aut.user_id) AS user_ids
            FROM table|ratings AS r
            {$this->join('posts', 'INNER JOIN')}
            {$this->join('assigned_posts', 'LEFT JOIN')}
            {$this->join('assigned_terms', 'LEFT JOIN')}
            {$this->join('assigned_users', 'LEFT JOIN')}
            WHERE 1=1
            AND r.review_id IN ({$reviewIds})
            AND p.post_type = '{$postType}'
            GROUP BY r.ID
            {$orderBy}
        ");
    }

    protected function queryRevisionIds(int $reviewId): string
    {
        $sql = "
            SELECT ID
            FROM table|posts
            WHERE post_type = 'revision' AND post_parent = %d
        ";
        return $this->sql($sql, $reviewId);
    }

    protected function queryTotalReviews(): string
    {
        return $this->sql("
            SELECT COUNT(DISTINCT r.ID) AS count
            FROM table|ratings AS r
            {$this->sqlJoin()}
            {$this->sqlWhere()}
        ");
    }
}
