<?php

namespace GeminiLabs\SiteReviews\Commands\Import;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Database\ImportManager;
use GeminiLabs\SiteReviews\Defaults\ImportResultDefaults;
use GeminiLabs\SiteReviews\Request;

class ImportReviews extends AbstractCommand
{
    protected int $limit;
    protected int $offset;
    protected array $response;

    public function __construct(Request $request)
    {
        $this->limit = max(1, $request->cast('per_page', 'int'));
        $this->offset = $this->limit * (max(1, $request->cast('page', 'int')) - 1);
        $this->response = [];
    }

    public function handle(): void
    {
        $this->response = glsr(ImportManager::class)->import($this->limit, $this->offset);
    }

    public function response(): array
    {
        return glsr(ImportResultDefaults::class)->restrict(
            wp_parse_args([
                /* translators: %1$d: number of reviews processed, %2$d: total number of reviews */
                'message' => _x('Processed %1$d of %2$d reviews', 'admin-text', 'site-reviews'),
            ], $this->response)
        );
    }
}
