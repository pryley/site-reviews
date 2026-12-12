<?php

namespace GeminiLabs\SiteReviews\Commands\Import;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Database\ImportManager;
use GeminiLabs\SiteReviews\Defaults\ImportResultDefaults;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Request;

class ImportReviews extends AbstractCommand
{
    protected string $dateFormat;
    protected int $limit;
    protected int $offset;
    protected array $response;

    public function __construct(Request $request)
    {
        $this->dateFormat = Str::restrictTo(ProcessCsvFile::ALLOWED_DATE_FORMATS, $request->cast('date_format', 'string'), 'Y-m-d', true);
        $this->limit = max(1, $request->cast('per_page', 'int'));
        $this->offset = $this->limit * (max(1, $request->cast('page', 'int')) - 1);
        $this->response = [];
    }

    public function handle(): void
    {
        $this->response = glsr(ImportManager::class)->import($this->limit, $this->offset);
        $this->pass();
    }

    public function response(): array
    {
        $response = glsr(ImportResultDefaults::class)->restrict(
            wp_parse_args([
                /* translators: %1$d: number of reviews processed, %2$d: total number of reviews */
                'message' => _x('Processed %1$d of %2$d reviews', 'admin-text', 'site-reviews'),
            ], $this->response)
        );
        $response['rows'] = glsr(ImportManager::class)->encodeRows(
            array_map($this->row(...), $response['rows'])
        );
        return $response;
    }

    /**
     * The staged row with its date in the file's format and its formulas escaped.
     */
    protected function row(array $values): array
    {
        $date = \DateTime::createFromFormat('Y-m-d H:i:s', $values['date'] ?? '');
        if (false !== $date) {
            $values['date'] = $date->format($this->dateFormat);
        }
        return ProcessCsvFile::escaper()->escapeRecord($values);
    }
}
