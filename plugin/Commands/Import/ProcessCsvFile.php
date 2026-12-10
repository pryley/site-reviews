<?php

namespace GeminiLabs\SiteReviews\Commands\Import;

use GeminiLabs\League\Csv\Bom;
use GeminiLabs\League\Csv\CannotInsertRecord;
use GeminiLabs\League\Csv\CharsetConverter;
use GeminiLabs\League\Csv\EscapeFormula;
use GeminiLabs\League\Csv\Exception;
use GeminiLabs\League\Csv\Info;
use GeminiLabs\League\Csv\Reader;
use GeminiLabs\League\Csv\Statement;
use GeminiLabs\League\Csv\Writer;
use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Concerns\Upload;
use GeminiLabs\SiteReviews\Database\ImportManager;
use GeminiLabs\SiteReviews\Defaults\SubmittedFieldsDefaults;
use GeminiLabs\SiteReviews\Exceptions\FileNotFoundException;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Modules\Avatars\InitialsAvatar;
use GeminiLabs\SiteReviews\Modules\Date;
use GeminiLabs\SiteReviews\Modules\Diagnostics\Dump;
use GeminiLabs\SiteReviews\Modules\Html\ReviewForm;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Modules\Rating;
use GeminiLabs\SiteReviews\Modules\Validators\LengthValidator;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\UploadedFile;

class ProcessCsvFile extends AbstractCommand
{
    use Upload;

    public const ALLOWED_DATE_FORMATS = [
        'd-m-Y', 'd-m-Y H:i', 'd-m-Y H:i:s',
        'd/m/Y', 'd/m/Y H:i', 'd/m/Y H:i:s',
        'm-d-Y', 'm-d-Y H:i', 'm-d-Y H:i:s',
        'm/d/Y', 'm/d/Y H:i', 'm/d/Y H:i:s',
        'Y-m-d', 'Y-m-d H:i', 'Y-m-d H:i:s',
        'Y/m/d', 'Y/m/d H:i', 'Y/m/d H:i:s',
    ];

    public const ALLOWED_DELIMITERS = [
        ',', ';',
    ];

    public const REQUIRED_KEYS = [
        'date', 'rating',
    ];

    protected string $dateFormat;

    protected string $delimiter;

    protected array $errors;

    /** @var ReviewForm[] the form of each value in the form column */
    protected array $forms = [];

    protected int $skipped;

    protected int $total;

    public function __construct(Request $request)
    {
        $this->dateFormat = Str::restrictTo(static::ALLOWED_DATE_FORMATS, $request->date_format, 'Y-m-d', true);
        $this->delimiter = Str::restrictTo(static::ALLOWED_DELIMITERS, $request->delimiter, '');
        $this->errors = [];
        $this->skipped = 0;
        $this->total = 0;
    }

    /**
     * The formula escaper of the plugin's CSV files.
     */
    public static function escaper(): EscapeFormula
    {
        return new EscapeFormula();
    }

    public function handle(): void
    {
        try {
            $file = $this->file();
        } catch (FileNotFoundException $e) {
            glsr(Notice::class)->addError(esc_html($e->getMessage()));
            $this->fail();
            return;
        }
        if (!$this->validateFile($file)) {
            $this->fail();
            return;
        }
        if (glsr(ImportManager::class)->locked()) {
            glsr(Notice::class)->addError(
                _x('Another import is already running. Please try again in a couple of minutes.', 'admin-text', 'site-reviews')
            );
            $this->fail();
            return;
        }
        glsr(ImportManager::class)->lock();
        if (!$this->process($file)) {
            glsr(ImportManager::class)->unlock();
            $this->fail();
        }
    }

    public function response(): array
    {
        return [
            'errors' => $this->errors,
            'notices' => glsr(Notice::class)->get(), // this should be empty on success
            'skipped' => $this->skipped,
            'total' => $this->total,
        ];
    }

    protected function formatRecord(array $record): array
    {
        if (!empty($record['date'])) {
            // The "!" resets every field the format does not mention. Without it,
            // DateTime::createFromFormat() fills them from the CURRENT time.
            $date = \DateTime::createFromFormat('!'.$this->dateFormat, $record['date']);
            $record['date'] = $date->format('Y-m-d H:i:s'); // format the provided date
        }
        if (glsr(InitialsAvatar::class)->isGeneratedUrl($record['avatar'] ?? '')) {
            $record['avatar'] = ''; // discard locally generated avatar SVG URLs
        }
        return $record;
    }

    protected function process(UploadedFile $file): bool
    {
        glsr(ImportManager::class)->markImporting();
        glsr(ImportManager::class)->flush(); // flush the temporary table in the database
        glsr(ImportManager::class)->unlinkTempFile(); // delete the temporary import file if it exists
        try {
            wp_raise_memory_limit('admin');
            $reader = $this->reader($file->getPathname());
            $header = array_map('trim', $reader->getHeader());
            if (!empty(array_diff(static::REQUIRED_KEYS, $header))) {
                throw new Exception(_x('The CSV file could not be imported. Please verify the following details and try again:', 'admin-text', 'site-reviews'));
            }
            $filePath = glsr(ImportManager::class)->tempFilePath();
            $writer = $this->writer($filePath);
            $writer->insertOne($header);
            $records = (new Statement())
                ->where(fn (array $record) => !empty(array_filter($record, 'trim'))) // remove empty rows
                ->where(fn (array $record) => $this->validateRecord($record))
                ->process($reader, $header);
            $writer->insertAll((function () use ($records) {
                $escaper = static::escaper();
                $staged = [];
                foreach ($records as $record) {
                    $record = $this->formatRecord($escaper->unescapeRecord($record));
                    if (!$this->validateLength($record)) {
                        continue;
                    }
                    $hash = $this->submittedHash($record);
                    if (isset($staged[$hash])) {
                        $this->errors['duplicate'] = _x('Duplicate row', 'admin-text', 'site-reviews');
                        ++$this->skipped;
                        continue;
                    }
                    $staged[$hash] = true;
                    ++$this->total; // count them on the way past: they are only read once
                    yield $record;
                }
            })());
            glsr(ImportManager::class)->prepare(); // create a temporary table for importing
            return true;
        } catch (CannotInsertRecord $e) {
            glsr(Notice::class)->addError(_x('Unable to process a row in the CSV document:', 'admin-text', 'site-reviews'), [
                esc_html(glsr(Dump::class)->dump($e->getRecord())), // the record is the file's text
            ]);
        } catch (Exception $e) {
            glsr(Notice::class)->addError(esc_html($e->getMessage()), [
                '👉🏼 '._x('Does the CSV file include all required columns?', 'admin-text', 'site-reviews'),
                '👉🏼 '._x('Have you named all of the columns in the CSV file?', 'admin-text', 'site-reviews'),
                '👉🏼 '._x('Have you removed all empty columns from the CSV file?', 'admin-text', 'site-reviews'),
                '👉🏼 '._x('Have you selected the correct delimiter?', 'admin-text', 'site-reviews'),
                '👉🏼 '._x('Is the CSV file encoded as UTF-8?', 'admin-text', 'site-reviews'),
            ]);
        } catch (\OutOfRangeException|\Exception|\TypeError $e) {
            glsr(Notice::class)->addError(esc_html($e->getMessage()));
        }
        glsr(ImportManager::class)->unlinkTempFile();
        return false;
    }

    /**
     * @throws Exception
     */
    protected function reader(string $filepath): Reader
    {
        $reader = Reader::from($filepath);
        $reader->setEscape(''); // a backslash is text
        if (empty($this->delimiter)) {
            $delimiters = Info::getDelimiterStats($reader, static::ALLOWED_DELIMITERS);
            $delimiters = array_keys(array_filter($delimiters));
            if (1 !== count($delimiters)) {
                throw new Exception(_x('Cannot detect the delimiter used in the CSV file (supported delimiters are comma and semicolon).', 'admin-text', 'site-reviews'));
            }
            $this->delimiter = $delimiters[0];
        }
        $reader->setDelimiter($this->delimiter);
        $reader->setHeaderOffset(0);
        $reader->skipEmptyRecords();
        $reader->addFormatter(fn (array $record) => array_map('trim', $record));
        if ($reader->supportsStreamFilterOnRead()) {
            $bom = Bom::tryFromSequence($reader);
            // A UTF-8 BOM needs no transcoding, so only UTF-16 and UTF-32 are converted.
            // addTo() appends the filter to the reader and hands back the same object.
            if (null !== $bom && ($bom->isUtf16() || $bom->isUtf32())) {
                CharsetConverter::addTo($reader, $bom->encoding(), 'utf-8');
            }
        }
        return $reader;
    }

    /**
     * The staging copy of CreateReview::submitted()'s hash. It hashes the
     * request before the review/request action fires, so rows that only a
     * listener mutation makes identical are left to the stage 2 lookup.
     */
    protected function submittedHash(array $record): string
    {
        $values = (new Request($record))->toArray();
        $values = glsr(SubmittedFieldsDefaults::class)->filter($values);
        return md5(maybe_serialize($values));
    }

    protected function validateFile(UploadedFile $file): bool
    {
        if (!$file->isValid()) {
            glsr(Notice::class)->addError(esc_html($file->getErrorMessage()));
            return false;
        }
        if (!$file->hasMimeType('text/csv')) {
            glsr(Notice::class)->addError(sprintf(
                /* translators: %s: detected mime type */
                _x('The import file does not look like a valid CSV file (detected: %s). If this is incorrect, make sure that your server is configured to detect mime types.', 'admin-text', 'site-reviews'),
                esc_html($file->getMimeType())
            ));
            return false;
        }
        return true;
    }

    protected function validateLength(array $record): bool
    {
        $form = $this->forms[$record['form'] ?? ''] ??= new ReviewForm([], $record);
        $validator = new LengthValidator(new Request($record), $form);
        if ($validator->isValid()) {
            return true;
        }
        foreach (array_keys($validator->errors()) as $column) {
            /* translators: %s: column name */
            $this->errors["{$column}_length"] = sprintf(_x('The %s is too long', 'admin-text', 'site-reviews'), $column);
        }
        ++$this->skipped;
        return false;
    }

    protected function validateRecord(array $record): bool
    {
        $record = array_map('trim', $record);
        $required = [
            'date' => glsr(Date::class)->isDate(Arr::getAs('string', $record, 'date'), $this->dateFormat),
            'rating' => glsr(Rating::class)->isValid(Arr::getAs('int', $record, 'rating')),
        ];
        if (2 === count(array_filter($required))) {
            return true;
        }
        $errorMessages = [
            'date' => _x('Incorrect date format', 'admin-text', 'site-reviews'),
            'rating' => _x('Empty or invalid rating', 'admin-text', 'site-reviews'),
        ];
        $errors = array_intersect_key($errorMessages, array_diff_key($required, array_filter($required)));
        $this->errors = array_merge($this->errors, $errors);
        ++$this->skipped;
        return false;
    }

    protected function writer(string $filePath): Writer
    {
        $writer = Writer::from($filePath, 'w+');
        $writer->setEscape(''); // a backslash is text
        $writer->addFormatter(static::escaper()->escapeRecord(...));
        return $writer;
    }
}
