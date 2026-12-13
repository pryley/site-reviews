<?php

namespace GeminiLabs\SiteReviews\Database;

use GeminiLabs\League\Csv\Reader;
use GeminiLabs\League\Csv\Statement;
use GeminiLabs\League\Csv\TabularDataReader;
use GeminiLabs\League\Csv\Writer;
use GeminiLabs\SiteReviews\Commands\Import\ProcessCsvFile;
use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Tables\TableTmp;
use GeminiLabs\SiteReviews\Defaults\ImportResultDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Review;

class ImportManager
{
    /**
     * The seconds an import lock lasts after the last page request.
     */
    public const LOCK_EXPIRATION = 120;

    public const LOOKUP_CHUNK = 50;

    /**
     * The rows as CSV text in base64.
     *
     * @param array[] $rows
     */
    public function encodeRows(array $rows): string
    {
        $writer = Writer::fromString('');
        $writer->setEscape(''); // write a backslash as text
        $writer->insertAll($rows);
        return base64_encode($writer->toString());
    }

    /**
     * The iconv name and label of each encoding in the File Encoding dropdown.
     *
     * @return array<string, string>
     */
    public function encodings(): array
    {
        $encodings = [
            'CP874' => _x('Thai (Windows-874)', 'admin-text', 'site-reviews'),
            'CP932' => _x('Japanese (Windows-932)', 'admin-text', 'site-reviews'),
            'CP936' => _x('Chinese Simplified (Windows-936)', 'admin-text', 'site-reviews'),
            'CP949' => _x('Korean (Windows-949)', 'admin-text', 'site-reviews'),
            'CP950' => _x('Chinese Traditional (Windows-950)', 'admin-text', 'site-reviews'),
            'WINDOWS-1250' => _x('Central European (Windows-1250)', 'admin-text', 'site-reviews'),
            'WINDOWS-1251' => _x('Cyrillic (Windows-1251)', 'admin-text', 'site-reviews'),
            'WINDOWS-1252' => _x('Western European (Windows-1252)', 'admin-text', 'site-reviews'),
            'WINDOWS-1253' => _x('Greek (Windows-1253)', 'admin-text', 'site-reviews'),
            'WINDOWS-1254' => _x('Turkish (Windows-1254)', 'admin-text', 'site-reviews'),
            'WINDOWS-1255' => _x('Hebrew (Windows-1255)', 'admin-text', 'site-reviews'),
            'WINDOWS-1256' => _x('Arabic (Windows-1256)', 'admin-text', 'site-reviews'),
            'WINDOWS-1257' => _x('Baltic (Windows-1257)', 'admin-text', 'site-reviews'),
            'WINDOWS-1258' => _x('Vietnamese (Windows-1258)', 'admin-text', 'site-reviews'),
        ];
        asort($encodings);
        return $encodings;
    }

    public function flush(): void
    {
        glsr(TableTmp::class)->drop();
    }

    public function import(int $limit = 1, int $offset = 0): array
    {
        $this->markImporting();
        $this->lock();
        set_time_limit(0);
        wp_raise_memory_limit('admin');
        wp_defer_term_counting(true);
        wp_suspend_cache_invalidation(true);
        $result = glsr(ImportResultDefaults::class)->defaults();
        $buffer = [];
        foreach ($this->records($limit, $offset) as $values) {
            $buffer[] = $values;
            if (static::LOOKUP_CHUNK === count($buffer)) {
                $this->importRecords($buffer, $result);
                $buffer = [];
            }
        }
        if (!empty($buffer)) {
            $this->importRecords($buffer, $result);
        }
        wp_defer_term_counting(false);
        wp_suspend_cache_invalidation(false);
        return glsr(ImportResultDefaults::class)->restrict($result);
    }

    public function importAttachments(int $limit = 1, int $offset = 0): array
    {
        $this->markImporting();
        $this->lock();
        set_time_limit(0);
        wp_raise_memory_limit('image');
        wp_suspend_cache_invalidation(true);
        $limit = max(1, $limit);
        $offset = max(0, $offset);
        $result = glsr()->filterArray('import/reviews/attachments', [], $limit, $offset);
        wp_suspend_cache_invalidation(false);
        return glsr(ImportResultDefaults::class)->restrict($result);
    }

    public function importedReview(string $submittedHash): ?Review
    {
        $reviewIds = $this->importedReviewIds([$submittedHash]);
        if (empty($reviewIds[$submittedHash])) {
            return null;
        }
        $review = glsr_get_review($reviewIds[$submittedHash]);
        if (!$review->isValid()) {
            return null;
        }
        return $review;
    }

    /**
     * The ID of the oldest imported review that matches each hash.
     *
     * @return array submitted_hash => review_id
     */
    public function importedReviewIds(array $submittedHashes): array
    {
        if (empty($submittedHashes)) {
            return [];
        }
        $query = glsr(Query::class);
        $sql = $query->sql("
            SELECT pm.meta_value AS submitted_hash, MIN(p.ID) AS review_id
            FROM table|posts AS p
            INNER JOIN table|postmeta AS pm ON (pm.post_id = p.ID)
            WHERE 1=1
            AND p.post_type = %s
            AND pm.meta_key = '_submitted_hash'
            AND pm.meta_value IN ({$query->placeholders($submittedHashes)})
            GROUP BY pm.meta_value
        ", glsr()->post_type, ...Cast::toArrayString(array_values($submittedHashes)));
        $results = glsr(Database::class)->dbGetResults($sql, \ARRAY_A);
        return array_column(Arr::consolidate($results), 'review_id', 'submitted_hash');
    }

    public function lock(): void
    {
        set_transient(glsr()->prefix.'import_lock', time(), static::LOCK_EXPIRATION);
    }

    public function locked(): bool
    {
        return false !== get_transient(glsr()->prefix.'import_lock');
    }

    public function markImporting(): void
    {
        if (!defined('WP_IMPORTING')) {
            define('WP_IMPORTING', true);
        }
    }

    /**
     * Delete the CSV file of the last import and return the path for a new one.
     */
    public function newTempFile(): string
    {
        $this->unlinkTempFile();
        $name = sprintf('import-%s.csv', strtolower(wp_generate_password(32, false))); // no special characters
        update_option(glsr()->prefix.'import_file', $name, false); // not autoloaded
        return $this->tempFilePath();
    }

    public function prepare(): void
    {
        glsr(TableTmp::class)->create();
    }

    public function records(int $limit = 1, int $offset = 0): TabularDataReader
    {
        $this->prepare();
        $reader = Reader::from($this->tempFilePath());
        $reader->setEscape(''); // read a backslash as text
        $reader->setHeaderOffset(0);
        $reader->addFormatter(ProcessCsvFile::escaper()->unescapeRecord(...));
        return (new Statement())
            ->offset(max(0, $offset))
            ->limit(max(1, $limit))
            ->process($reader);
    }

    /**
     * The path of the temporary CSV file or '' when there isn't one.
     */
    public function tempFilePath(): string
    {
        $name = sanitize_file_name(Cast::toString(get_option(glsr()->prefix.'import_file')));
        return '' === $name ? '' : $this->tempDir().$name;
    }

    /**
     * Delete the temporary CSV file of older plugin versions.
     */
    public function unlinkOldTempFile(): void
    {
        $path = wp_get_upload_dir()['basedir'].'/'.glsr()->id.'/temp/import.csv';
        if (is_file($path)) {
            unlink($path);
        }
    }

    public function unlinkTempFile(): bool
    {
        $path = $this->tempFilePath();
        delete_option(glsr()->prefix.'import_file');
        if (!is_file($path)) {
            return false;
        }
        unlink($path);
        return true;
    }

    public function unlock(): void
    {
        delete_transient(glsr()->prefix.'import_lock');
    }

    protected function importRecords(array $records, array &$result): void
    {
        $items = [];
        foreach ($records as $values) {
            $request = new Request($values);
            $command = new CreateReview($request);
            $submitted = $command->submitted();
            if (empty($submitted['submitted'])) {
                ++$result['skipped'];
                continue;
            }
            $items[] = [$request, $command, $submitted['submitted_hash'], $values];
        }
        $reviewIds = $this->importedReviewIds(array_unique(array_column($items, 2)));
        foreach ($items as [$request, $command, $hash, $values]) {
            $review = empty($reviewIds[$hash]) ? null : glsr_get_review($reviewIds[$hash]);
            if ($review?->isValid()) {
                $result['attachments'] += glsr()->filterInt('import/review/attachments', 0, $request, $review, false);
                ++$result['duplicates'];
                ++$result['skipped'];
                continue;
            }
            if ($review = glsr(ReviewManager::class)->create($command)) {
                $reviewIds[$hash] = $review->ID; // match later duplicates in this chunk
                $result['attachments'] += glsr()->filterInt('import/review/attachments', 0, $request, $review, true);
                ++$result['imported'];
                continue;
            }
            $result['rows'][] = $values;
            ++$result['failed'];
            ++$result['fixable'];
            ++$result['skipped'];
        }
    }

    protected function tempDir(): string
    {
        $uploads = wp_upload_dir();
        if (!file_exists($uploads['basedir'])) {
            $uploads = wp_upload_dir(null, true, true); // refresh the cached uploads path
        }
        $dir = trailingslashit($uploads['basedir']).glsr()->id.'/import/';
        $files = [
            $dir.'.htaccess' => 'deny from all',
            $dir.'index.php' => '<?php',
        ];
        foreach ($files as $file => $contents) {
            if (wp_mkdir_p($dir) && !file_exists($file)) {
                file_put_contents($file, $contents);
            }
        }
        return $dir;
    }
}
