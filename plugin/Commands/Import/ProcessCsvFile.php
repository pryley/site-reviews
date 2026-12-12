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

    protected string $encoding;

    protected array $errors;

    /** @var ReviewForm[] the form of each value in the form column */
    protected array $forms = [];

    /** @var string[] */
    protected array $header = [];

    /** @var array[] the skipped rows that can be fixed */
    protected array $rows = [];

    protected int $skipped;

    protected int $total;

    public function __construct(Request $request)
    {
        $this->dateFormat = Str::restrictTo(static::ALLOWED_DATE_FORMATS, $request->date_format, 'Y-m-d', true);
        $this->delimiter = Str::restrictTo(static::ALLOWED_DELIMITERS, $request->delimiter, '');
        $this->encoding = Str::restrictTo(array_keys(glsr(ImportManager::class)->encodings()), $request->cast('encoding', 'string'), '', true);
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
            'fixable' => count($this->rows),
            'header' => glsr(ImportManager::class)->encodeRows([$this->header]),
            'notices' => glsr(Notice::class)->get(), // this should be empty on success
            'rows' => glsr(ImportManager::class)->encodeRows($this->rows),
            'skipped' => $this->skipped,
            'total' => $this->total,
        ];
    }

    /**
     * Convert the reader's records to UTF-8 when the file is in another encoding.
     *
     * @throws \UnexpectedValueException
     */
    protected function applyEncoding(Reader $reader): void
    {
        if ($this->isUtf8($reader)) {
            $this->encoding = ''; // the file needs no conversion
        } elseif ('' === $this->encoding) {
            throw new \UnexpectedValueException(_x('This file isn\'t saved as UTF-8 so its letters can\'t be read safely. Choose the file\'s language under File Encoding and import it again. You can also save the file as "CSV UTF-8" in your spreadsheet app.', 'admin-text', 'site-reviews'));
        }
        $reader->addFormatter($this->convertRecord(...));
    }

    /**
     * The record with its values converted to UTF-8.
     *
     * @throws \UnexpectedValueException
     */
    protected function convertRecord(array $record): array
    {
        if ('' === $this->encoding) {
            return $record;
        }
        set_error_handler(fn () => true, \E_NOTICE); // iconv raises a notice for an unknown byte
        try {
            foreach ($record as $key => $value) {
                $value = iconv($this->encoding, 'UTF-8', (string) $value);
                if (false === $value) {
                    throw new \UnexpectedValueException(sprintf(
                        /* translators: %s: the selected File Encoding */
                        _x('This file doesn\'t match "%s". Choose a different File Encoding and import it again. You can also save the file as "CSV UTF-8" in your spreadsheet app.', 'admin-text', 'site-reviews'),
                        glsr(ImportManager::class)->encodings()[$this->encoding]
                    ));
                }
                $record[$key] = $value;
            }
        } finally {
            restore_error_handler();
        }
        return $record;
    }

    protected function formatRecord(array $record): array
    {
        if (!empty($record['date'])) {
            // "!" resets the fields missing from the format
            $date = \DateTime::createFromFormat('!'.$this->dateFormat, $record['date']);
            $record['date'] = $date->format('Y-m-d H:i:s');
        }
        if (glsr(InitialsAvatar::class)->isGeneratedUrl($record['avatar'] ?? '')) {
            $record['avatar'] = ''; // discard locally generated avatar SVG URLs
        }
        return $record;
    }

    /**
     * Check if most of the file's values with a byte above 0x7F are UTF-8.
     */
    protected function isUtf8(Reader $reader): bool
    {
        $invalid = $valid = 0;
        foreach ($reader as $record) {
            foreach ($record as $value) {
                if (!preg_match('/[\x80-\xFF]/', (string) $value)) {
                    continue; // ASCII reads the same in every encoding
                }
                if (mb_check_encoding($value, 'UTF-8')) {
                    ++$valid;
                } else {
                    ++$invalid;
                }
            }
        }
        return 0 === $invalid || $valid > $invalid;
    }

    protected function process(UploadedFile $file): bool
    {
        glsr(ImportManager::class)->markImporting();
        glsr(ImportManager::class)->flush(); // flush the temporary table in the database
        glsr(ImportManager::class)->unlinkTempFile();
        try {
            wp_raise_memory_limit('admin');
            $reader = $this->reader($file->getPathname());
            $this->applyEncoding($reader);
            $header = $this->convertRecord(array_map('trim', $reader->getHeader()));
            if (!empty(array_diff(static::REQUIRED_KEYS, $header))) {
                throw new Exception(_x('The CSV file could not be imported. Please verify the following details and try again:', 'admin-text', 'site-reviews'));
            }
            $filePath = glsr(ImportManager::class)->tempFilePath();
            $writer = $this->writer($filePath);
            $writer->insertOne($header);
            $this->header = $header;
            $records = (new Statement())
                ->where(fn (array $record) => !empty(array_filter($record, 'trim'))) // remove empty rows
                ->where(fn (array $record) => $this->validateEncoding($record))
                ->where(fn (array $record) => $this->validateRecord($record))
                ->process($reader, $header);
            $writer->insertAll((function () use ($records) {
                $escaper = static::escaper();
                $staged = [];
                foreach ($records as $row) {
                    $record = $this->formatRecord($escaper->unescapeRecord($row));
                    if (!$this->validateLength($record)) {
                        $this->rows[] = $row;
                        continue;
                    }
                    $hash = $this->submittedHash($record);
                    if (isset($staged[$hash])) {
                        $this->errors['duplicate'] = _x('Duplicate row', 'admin-text', 'site-reviews');
                        ++$this->skipped;
                        continue;
                    }
                    $staged[$hash] = true;
                    ++$this->total; // count the rows while reading them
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
            // only convert UTF-16 and UTF-32
            if (null !== $bom && ($bom->isUtf16() || $bom->isUtf32())) {
                CharsetConverter::addTo($reader, $bom->encoding(), 'utf-8');
            }
        }
        return $reader;
    }

    /**
     * The hash CreateReview::submitted() gives the record.
     */
    protected function submittedHash(array $record): string
    {
        $values = (new Request($record))->toArray();
        $values = glsr(SubmittedFieldsDefaults::class)->filter($values);
        return md5(maybe_serialize($values));
    }

    protected function validateEncoding(array $record): bool
    {
        $columns = array_keys(array_filter($record, fn ($value) => !mb_check_encoding((string) $value, 'UTF-8')));
        if (empty($columns)) {
            return true;
        }
        foreach ($columns as $column) {
            /* translators: %s: column name */
            $this->errors["{$column}_encoding"] = sprintf(_x('Invalid characters in the "%s" column', 'admin-text', 'site-reviews'), $column);
        }
        $this->rows[] = $record;
        ++$this->skipped;
        return false;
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
            $this->errors["{$column}_length"] = sprintf(_x('Too many characters in the "%s" column', 'admin-text', 'site-reviews'), $column);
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
        $this->rows[] = $record;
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
