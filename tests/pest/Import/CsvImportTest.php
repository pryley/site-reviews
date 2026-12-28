<?php

use GeminiLabs\SiteReviews\Commands\Import\ExportReviews;
use GeminiLabs\SiteReviews\Commands\Import\ImportReviews;
use GeminiLabs\SiteReviews\Commands\Import\ImportReviewsCleanup;
use GeminiLabs\SiteReviews\Commands\Import\ProcessCsvFile;
use GeminiLabs\SiteReviews\Commands\Review\CreateReview;
use GeminiLabs\SiteReviews\Controllers\ImportController;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Cache;
use GeminiLabs\SiteReviews\Database\ImportManager;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Database\Tables\TableTmp;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\UploadedFile;

use function GeminiLabs\SiteReviews\Tests\commitsTransaction;
use function GeminiLabs\SiteReviews\Tests\definesWpImporting;
use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The CSV import, end to end.
 *
 * A CSV becomes reviews in three moves, each a separate admin request because a big file cannot be
 * done in one:
 *
 *   ProcessCsvFile        reads the upload, drops the rows that would not import, and writes the
 *                         survivors to a temp CSV in uploads. Creates no reviews.
 *   ImportReviews         reads a page of that temp CSV and turns each row into a review. Called
 *                         repeatedly until the file is done.
 *   ImportReviewsCleanup  drops the temp table and file, and reports.
 *
 * WHY THIS SUITE RUNS LAST: ProcessCsvFile and ImportManager both define WP_IMPORTING, which
 * cannot be unset — so from the first test here it is defined for the rest of the process, and
 * nineteen places read it. It stops an import generating an avatar per review, a verification email
 * per review, geolocating every IP, flushing the page cache a thousand times, or treating a
 * spreadsheet row as a form submission: correct during an import, wrong everywhere else. So this is
 * the LAST suite in phpunit.xml. Move it and ThirdParty/CacheTest fails: it asserts WP_IMPORTING is
 * not defined, precisely so this cannot happen quietly.
 *
 * handle() cannot be reached past its first guard — it fetches the upload with
 * UploadedFile::isValid(), which asks is_uploaded_file(), and no CLI process received an HTTP
 * upload. process() takes the file it would have got, so the pipeline is driven from there. See
 * tests/pest/Integration/UploadedFileTest.
 */

beforeEach(function () {
    commitsTransaction(); // every test here does — see below
    definesWpImporting(); // and every test here does that too — which is why this suite runs last
    purgeEverythingThisSuiteCreates(); // the last run may have crashed out
    resetPluginState();
    wp_set_current_user(createUser(['role' => 'administrator']));
    glsr(Notice::class)->clear();
    glsr(ImportManager::class)->unlinkTempFile();
    glsr(ImportManager::class)->flush();
    glsr(ImportManager::class)->unlock(); // the lock transient commits with everything else here
});

afterEach(function () {
    $_FILES = [];
    glsr(ImportManager::class)->unlinkTempFile();
    glsr(ImportManager::class)->flush();
    glsr(ImportManager::class)->unlock();
    glsr(Notice::class)->clear();
    purgeEverythingThisSuiteCreates();
});

/**
 * THE TRANSACTION CANNOT PROTECT THIS SUITE — it cleans up after itself instead.
 *
 * TableTmp::create()/drop() are DDL, and MySQL implicitly COMMITs the open transaction on DDL, so
 * every test here commits what it has done and the ROLLBACK finds nothing to undo. Left alone the
 * reviews and users pile up: a test dedupes away the previous test's reviews, and the next whole
 * run collides on the users ("Sorry, that username already exists") in CommandTest, a different
 * suite. The COMMIT at the end is not optional — without it Pest.php's ROLLBACK would take the
 * cleanup with it.
 */
function purgeEverythingThisSuiteCreates(): void
{
    global $wpdb;

    // The ratings table's review_id FK is ON DELETE CASCADE, and the three assignment tables
    // cascade from ratings — so deleting the review posts empties all four (see
    // Database\Tables\AbstractTable::addForeignConstraint).
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->posts} WHERE post_type = %s", glsr()->post_type
    ));
    $wpdb->query(
        "DELETE r FROM {$wpdb->posts} r
         LEFT JOIN {$wpdb->posts} p ON (p.ID = r.post_parent)
         WHERE r.post_type = 'revision' AND p.ID IS NULL"
    );
    $wpdb->query(
        "DELETE pm FROM {$wpdb->postmeta} pm
         LEFT JOIN {$wpdb->posts} p ON (p.ID = pm.post_id)
         WHERE p.ID IS NULL"
    );
    $wpdb->query("DELETE FROM {$wpdb->users} WHERE ID > 1"); // 1 is the wp-env admin
    $wpdb->query(
        "DELETE um FROM {$wpdb->usermeta} um
         LEFT JOIN {$wpdb->users} u ON (u.ID = um.user_id)
         WHERE u.ID IS NULL"
    );
    $wpdb->query('COMMIT');
    wp_cache_flush();
}

/**
 * The file as ProcessCsvFile would have received it. Only the path is ever read
 * off it, so is_uploaded_file() never comes into it.
 */
function csvUpload(string $contents): UploadedFile
{
    // tempnam() CREATES its file, and the .csv sibling is a second one — without cleanup every
    // call leaks both to the OS temp dir for the life of the container.
    $base = tempnam(sys_get_temp_dir(), 'glsr');
    $path = $base.'.csv';
    file_put_contents($path, $contents);
    register_shutdown_function(function () use ($base, $path) {
        @unlink($base);
        @unlink($path); // the import may already have consumed/moved it
    });

    return new UploadedFile([
        'error' => \UPLOAD_ERR_OK,
        'name' => 'reviews.csv',
        'size' => strlen($contents),
        'tmp_name' => $path,
        'type' => 'text/csv',
    ]);
}

function processCsv(string $contents, array $args = []): ProcessCsvFile
{
    $command = new ProcessCsvFile(new Request(wp_parse_args($args, [
        'date_format' => 'Y-m-d',
        'delimiter' => ',',
    ])));
    protectedMethod(ProcessCsvFile::class, 'process')->invoke($command, csvUpload($contents));

    return $command;
}

/**
 * Two rows that import, one with a date the format cannot read, one with a rating
 * outside the scale.
 */
function csvFixture(string $delimiter = ','): string
{
    $rows = [
        ['date', 'rating', 'title', 'content', 'name', 'email'],
        ['2024-01-15', '5', 'Loved it', 'Would come back', 'Alice', 'alice@example.org'],
        ['2024-02-20', '3', 'It was fine', 'Nothing to report', 'Bob', 'bob@example.org'],
        ['the fifteenth', '4', 'Bad date', 'Skipped', 'Carol', 'carol@example.org'],
        ['2024-03-01', '9', 'Bad rating', 'Skipped', 'Dave', 'dave@example.org'],
    ];

    return implode("\n", array_map(fn ($row) => implode($delimiter, $row), $rows))."\n";
}

function importedReviewCount(): int
{
    return count(get_posts([
        'fields' => 'ids',
        'numberposts' => -1,
        'post_status' => 'any',
        'post_type' => glsr()->post_type,
    ]));
}

test('a csv becomes reviews', function () {
    // The whole pipeline: the only way to know the three commands agree about the temp file they
    // hand along.
    $command = processCsv(csvFixture());

    // Move one: good rows staged, bad ones counted and explained.
    //
    // skipped once came back doubled. Statement::process() returns a LAZY ResultSet (the where()
    // callbacks run on iteration), and iterating it twice — insertAll() then count() — ran
    // validateRecord() twice per row, so ++$this->skipped fired twice per skipped row and the admin
    // saw double (import.js hands stage 1's count to stage 4). The records are walked once now.
    $response = $command->response();
    expect($response['total'])->toBe(2)
        ->and($response['skipped'])->toBe(2)
        ->and($response['errors'])->toBe([
            'date' => 'Incorrect date format',
            'rating' => 'Empty or invalid rating',
        ]);
    expect(is_file(glsr(ImportManager::class)->tempFilePath()))->toBeTrue();
    expect(importedReviewCount())->toBe(0); // nothing is imported yet

    // Move two: the staged rows become reviews.
    $import = new ImportReviews(new Request(['page' => 1, 'per_page' => 10]));
    $import->handle();

    expect($import->response()['imported'])->toBe(2)
        ->and($import->response()['skipped'])->toBe(0)
        ->and($import->response()['message'])->toBe('Processed %1$d of %2$d reviews') // the progress text counts skipped rows too
        ->and(importedReviewCount())->toBe(2);

    // and they are reviews, not just posts: the rating came across too
    $reviews = glsr_get_reviews(['per_page' => 10])->reviews;
    expect(wp_list_pluck($reviews, 'title'))
        ->toContain('Loved it')
        ->toContain('It was fine');
    expect(wp_list_pluck($reviews, 'rating'))->toContain(5)->toContain(3);
    expect(wp_list_pluck($reviews, 'email'))->toContain('alice@example.org');

    // Move three: the temp file and table are cleared away.
    $cleanup = new ImportReviewsCleanup(new Request([
        'duplicates' => 0,
        'errors' => ['Incorrect date format'],
        'failed' => 0,
        'imported' => 2,
        'skipped' => 2,
    ]));
    $cleanup->handle();

    expect(is_file(glsr(ImportManager::class)->tempFilePath()))->toBeFalse();
    expect($cleanup->response()['notices'])
        ->toContain('2 reviews were imported')
        ->toContain('2 entries were skipped');
});

test('a row whose value is over a field\'s limit is skipped and the notice names its column', function () {
    $rows = [
        ['date', 'rating', 'title', 'content', 'name', 'email'],
        ['2024-01-15', '5', "'".'='.str_repeat('t', 249), 'Would come back', 'Alice', 'alice@example.org'], // 250 characters without the escape
        ['2024-02-20', '3', str_repeat('t', 251), 'Nothing to report', 'Bob', 'bob@example.org'],
        ['2024-02-21', '4', 'Long content', str_repeat('c', 10001), 'Carol', 'carol@example.org'],
    ];
    $command = processCsv(implode("\n", array_map(fn ($row) => implode(',', $row), $rows))."\n");
    $staged = $command->response();
    $import = new ImportReviews(new Request(['page' => 1, 'per_page' => 10]));
    $import->handle();
    $cleanup = new ImportReviewsCleanup(new Request(['errors' => $staged['errors'], 'imported' => 1, 'skipped' => $staged['skipped']]));
    $cleanup->handle();

    expect($staged['skipped'])->toBe(2)
        ->and($staged['total'])->toBe(1)
        ->and($import->response()['imported'])->toBe(1)
        ->and($import->response()['failed'])->toBe(0)
        ->and(importedReviewCount())->toBe(1)
        ->and($cleanup->response()['notices'])
            ->toContain('2 entries were skipped')
            ->toContain('<mark>Too many characters in the &quot;content&quot; column</mark>')
            ->toContain('<mark>Too many characters in the &quot;title&quot; column</mark>');
});

test('the same csv imported twice does not make the reviews twice', function () {
    // Every review carries a hash of what was submitted, and the importer checks for it before
    // creating anything — so an import that timed out halfway can be re-run without doubling.
    processCsv(csvFixture());
    (new ImportReviews(new Request(['page' => 1, 'per_page' => 10])))->handle();
    expect(importedReviewCount())->toBe(2);

    $again = new ImportReviews(new Request(['page' => 1, 'per_page' => 10]));
    $again->handle();

    expect($again->response()['imported'])->toBe(0)
        ->and($again->response()['skipped'])->toBe(2)
        ->and($again->response()['duplicates'])->toBe(2)
        ->and($again->response()['failed'])->toBe(0)
        ->and(importedReviewCount())->toBe(2);
});

test('the reviews are imported a page at a time', function () {
    // The admin calls ImportReviews once per page: a file of ten thousand rows will not import in
    // one request.
    processCsv(csvFixture());

    $first = new ImportReviews(new Request(['page' => 1, 'per_page' => 1]));
    $first->handle();
    expect($first->response()['imported'])->toBe(1)
        ->and(importedReviewCount())->toBe(1);

    $second = new ImportReviews(new Request(['page' => 2, 'per_page' => 1]));
    $second->handle();
    expect($second->response()['imported'])->toBe(1)
        ->and(importedReviewCount())->toBe(2);
});

test('the temp table is created for the import and dropped after it', function () {
    expect(glsr(TableTmp::class)->exists())->toBeFalse();

    processCsv(csvFixture());
    expect(glsr(TableTmp::class)->exists())->toBeTrue();

    (new ImportReviewsCleanup(new Request(['imported' => 2, 'skipped' => 0])))->handle();
    expect(glsr(TableTmp::class)->exists())->toBeFalse();
});

test('a cleanup that imported nothing deletes the file too', function () {
    processCsv(csvFixture());
    $path = glsr(ImportManager::class)->tempFilePath();
    expect(is_file($path))->toBeTrue();

    (new ImportReviewsCleanup(new Request(['imported' => 0, 'skipped' => 4])))->handle();

    expect(is_file($path))->toBeFalse();
});

test('each import stages its rows under a new file name, in a folder with guard files', function () {
    processCsv(csvFixture());
    $first = glsr(ImportManager::class)->tempFilePath();
    (new ImportReviewsCleanup(new Request(['imported' => 0, 'skipped' => 4])))->handle();

    processCsv(csvFixture());
    $second = glsr(ImportManager::class)->tempFilePath();

    expect(basename($first))->toMatch('/^import-[a-z0-9]{32}\.csv$/')
        ->and(basename($second))->toMatch('/^import-[a-z0-9]{32}\.csv$/')
        ->and($second)->not->toBe($first)
        ->and(is_file($first))->toBeFalse()
        ->and(is_file($second))->toBeTrue()
        ->and(dirname($second))->toEndWith('/site-reviews/import')
        ->and(file_get_contents(dirname($second).'/.htaccess'))->toBe('deny from all')
        ->and(is_file(dirname($second).'/index.php'))->toBeTrue();
});

test('a file bigger than one chunk is processed once, not once per chunk', function () {
    // ProcessCsvFile once looped over Reader::chunkBy(1000) while process()ing the whole reader
    // inside the loop — which read like a 2,500-row file processed three times and was in fact a
    // single pass (the chunk generator shared the reader's file handle, already at EOF after the
    // first process()). The chunk loop is gone: staging is one (new Statement())->process()
    // over the whole file. This test remains as the regression guard — a reintroduced loop that
    // really did re-process would double the total. 1,001 rows is two chunks' worth, the
    // smallest file that would tell.
    $rows = ['date,rating,title'];
    for ($i = 1; $i <= 1001; ++$i) {
        $rows[] = sprintf('2024-01-15,5,Review %d', $i);
    }
    $command = processCsv(implode("\n", $rows)."\n");

    expect($command->response()['total'])->toBe(1001); // and not 2002
});

test('the delimiter is worked out when it is not given', function () {
    // The import form lets you leave the delimiter blank, and a European CSV is
    // semicolon separated.
    $command = processCsv(csvFixture(';'), ['delimiter' => '']);

    expect($command->response()['total'])->toBe(2);
});

test('a file whose delimiter cannot be worked out is refused', function () {
    // Both a comma and a semicolon appear consistently, so there is no telling which
    // is the delimiter, and guessing would silently import nonsense.
    $ambiguous = "date,rating;title\n2024-01-15,5;Loved it\n2024-02-20,3;It was fine\n";
    $command = processCsv($ambiguous, ['delimiter' => '']);

    expect($command->response()['total'])->toBe(0);
    expect(glsr(Notice::class)->get())->toContain('Cannot detect the delimiter');
});

test('a failure the CSV catches do not cover is reported rather than fatal', function () {
    // Two catches cover League CSV's own failures. The third is the backstop for everything
    // else the staging run can raise: an SPL exception (CharsetConverter throws
    // OutOfRangeException on an encoding this build of mbstring does not carry) or a TypeError.
    // Neither is a \League\Csv\Exception, so without the backstop the admin request fatals.
    // The failure is injected at the staging step, the last thing the try block does.
    glsr()->bind(ImportManager::class, fn () => new class() extends ImportManager {
        public function prepare(): void
        {
            throw new \TypeError('the staging table could not be prepared');
        }
    }, true);
    try {
        $command = new ProcessCsvFile(new Request(['date_format' => 'Y-m-d', 'delimiter' => ',']));
        $ok = protectedMethod(ProcessCsvFile::class, 'process')->invoke($command, csvUpload(csvFixture()));

        expect($ok)->toBeFalse()
            ->and(glsr(Notice::class)->get())->toContain('the staging table could not be prepared');
    } finally {
        glsr()->bind(ImportManager::class, ImportManager::class, true);
    }
    expect(is_file(glsr(ImportManager::class)->tempFilePath()))->toBeFalse(); // and it cleaned up
});

test('a file missing a required column is refused, with the reasons', function () {
    // date and rating are the two columns a review cannot be built without.
    $command = processCsv("date,title\n2024-01-15,Loved it\n");

    expect($command->response()['total'])->toBe(0);
    expect(glsr(Notice::class)->get())
        ->toContain('The CSV file could not be imported')
        ->toContain('Does the CSV file include all required columns?');
    expect(is_file(glsr(ImportManager::class)->tempFilePath()))->toBeFalse(); // nothing staged
});

test('a row is only staged if its date and rating can be read', function (array $record, bool $expected) {
    $command = new ProcessCsvFile(new Request(['date_format' => 'Y-m-d', 'delimiter' => ',']));

    expect(protectedMethod(ProcessCsvFile::class, 'validateRecord')->invoke($command, $record))
        ->toBe($expected);
})->with([
    'good' => [['date' => '2024-01-15', 'rating' => '5'], true],
    'padded' => [['date' => ' 2024-01-15 ', 'rating' => ' 5 '], true], // whitespace is trimmed
    'wrong date format' => [['date' => '15/01/2024', 'rating' => '5'], false],
    'not a date' => [['date' => 'yesterday', 'rating' => '5'], false],
    'no date' => [['date' => '', 'rating' => '5'], false],
    'rating too high' => [['date' => '2024-01-15', 'rating' => '9'], false],
    // 0 is a rating: MIN_RATING is 0 and it means "unrated", which is why the CSV
    // template documents the range as 0-5. So an empty rating column is not a
    // reason to skip a row — it is an unrated review.
    'rating of zero' => [['date' => '2024-01-15', 'rating' => '0'], true],
    'no rating' => [['date' => '2024-01-15', 'rating' => ''], true],
]);

test('a date is rewritten into the format the database wants', function () {
    // The person importing says what format their dates are in; the database takes only one.
    // DateTime::createFromFormat() fills every field the format omits from the CURRENT time, and
    // twelve of the eighteen accepted formats leave it something to fill (six carry no time, six no
    // seconds) — which would stamp every review with the import's moment. The "!" formatRecord()
    // puts in front of the format zeroes them instead.
    $command = new ProcessCsvFile(new Request(['date_format' => 'd/m/Y', 'delimiter' => ',']));

    $record = protectedMethod(ProcessCsvFile::class, 'formatRecord')
        ->invoke($command, ['date' => '15/01/2024', 'rating' => '5']);

    expect($record['date'])->toBe('2024-01-15 00:00:00');
});

test('uploading the same csv twice does not import the reviews twice', function () {
    // What the date bug cost, and why it was worth fixing. ImportManager dedupes by a hash of the
    // submitted fields (CreateReview::submitted); `date` is in that hash (not in
    // SubmittedFieldsDefaults::$guarded), and `ip_address` is guarded, so the date is the only
    // field that can change between two readings of the same row. With twelve formats leaving a
    // field for the clock, processing the same file a second apart hashed every row differently and
    // re-imported everything — the dedupe held within one file but came apart across uploads, which
    // is exactly when a person reaches for it (the import timed out, so they upload again).
    $csv = "date,rating,title\n2024-01-15,5,Loved it\n";

    processCsv($csv);
    (new ImportReviews(new Request(['page' => 1, 'per_page' => 10])))->handle();
    expect(importedReviewCount())->toBe(1);

    sleep(1); // a second passes, as one does between two uploads
    processCsv($csv);
    (new ImportReviews(new Request(['page' => 1, 'per_page' => 10])))->handle();

    expect(importedReviewCount())->toBe(1); // and not 2
});

test('an avatar the plugin drew itself is not imported back in', function () {
    // The generated avatars are SVGs served from the plugin's own URL. Importing one
    // would pin a review to an avatar that only exists on the site it came from.
    $command = new ProcessCsvFile(new Request(['date_format' => 'Y-m-d', 'delimiter' => ',']));
    $format = protectedMethod(ProcessCsvFile::class, 'formatRecord');

    $generated = $format->invoke($command, [
        'avatar' => 'https://example.org/wp-content/plugins/'.glsr()->id.'/avatars/AB.svg',
    ]);
    $real = $format->invoke($command, [
        'avatar' => 'https://secure.gravatar.com/avatar/1234',
    ]);

    expect($generated['avatar'])->toBe('')
        ->and($real['avatar'])->toBe('https://secure.gravatar.com/avatar/1234');
});

test('an upload that is not there is reported rather than imported', function () {
    // handle()'s one reachable path: $_FILES holds nothing, so the file it builds
    // has an error code PHP never issues and isValid() turns it away.
    $_FILES = [];
    $command = new ProcessCsvFile(new Request(['date_format' => 'Y-m-d', 'delimiter' => ',']));

    $command->handle();

    expect($command->successful())->toBeFalse();
    expect(glsr(Notice::class)->get())->toContain('notice-error');
});

/*
 * The geolocation columns.
 *
 * ImportController::filterReviewPostData fires on review/create/post_data, but ONLY during an import
 * (it checks WP_IMPORTING) — which is why it is tested here, in the one suite where that constant is
 * defined. It lifts the row's geolocation_* fields into the _geolocation meta the plugin reads back.
 * StatDefaults decides which survive; rating_id belongs to the ratings table, not the meta, and is
 * dropped.
 */

test('an imported review carries its geolocation columns into meta, minus the rating id', function () {
    // The whole filter hinges on WP_IMPORTING. An import test defines it as a side effect, but not
    // necessarily before this one under test:random — so define it here (the beforeEach's
    // definesWpImporting() is what tells Pest.php that is expected).
    if (!defined('WP_IMPORTING')) {
        define('WP_IMPORTING', true);
    }

    // The request is set directly rather than through the constructor: the filter's contract is
    // "given a create command whose request holds geolocation_* keys, add the meta", and this is the
    // request as ProcessCsvFile hands it over, geolocation columns and all.
    $command = new CreateReview(new Request());
    $command->request = new Request([
        'geolocation_country' => 'US',
        'geolocation_city' => 'Springfield',
        'geolocation_region' => 'IL',
        'geolocation_rating_id' => 99, // belongs to the ratings table — must not survive into meta
    ]);

    $data = glsr(ImportController::class)->filterReviewPostData(['meta_input' => []], $command);

    expect($data['meta_input'])->toHaveKey('_geolocation');
    $geolocation = $data['meta_input']['_geolocation'];
    expect($geolocation['country'])->toBe('US')
        ->and($geolocation['city'])->toBe('Springfield')
        ->and($geolocation['region'])->toBe('IL')
        ->and($geolocation)->not->toHaveKey('rating_id');
});

test('without geolocation columns the review meta is left untouched', function () {
    // The common import: no geolocation data on the row, so insertGeolocationMeta finds nothing and
    // adds no _geolocation key rather than an empty one.
    if (!defined('WP_IMPORTING')) {
        define('WP_IMPORTING', true);
    }
    $command = new CreateReview(new Request());
    $command->request = new Request(['title' => 'A review with no location']);

    $data = glsr(ImportController::class)->filterReviewPostData(['meta_input' => ['existing' => 'kept']], $command);

    expect($data['meta_input'])->toBe(['existing' => 'kept']);
});

/*
 * The two encodings the reader transcodes, and the one file it never receives.
 */

test('a UTF-16 CSV is transcoded to UTF-8 before it is read', function () {
    // Windows spreadsheet exports are often UTF-16 with a byte-order mark; the reader detects the BOM
    // and converts, rather than reading the bytes as garbage.
    $content = "\xFF\xFE".mb_convert_encoding(csvFixture(), 'UTF-16LE', 'UTF-8');

    $command = processCsv($content);

    expect($command->response()['total'])->toBe(2); // the two importable rows, read through the transcode
});

test('a UTF-32 CSV is transcoded to UTF-8 before it is read', function () {
    $content = "\xFF\xFE\x00\x00".mb_convert_encoding(csvFixture(), 'UTF-32LE', 'UTF-8');

    $command = processCsv($content);

    expect($command->response()['total'])->toBe(2);
});

test('a process job whose uploaded file has vanished is reported, not fatal', function () {
    // handle() (as opposed to the process() the other tests drive) opens the file itself, and the
    // temp copy can be gone by the time it looks — a FileNotFoundException it must catch.
    $path = tempnam(sys_get_temp_dir(), 'glsr').'.csv';
    file_put_contents($path, csvFixture());
    unlink($path); // the temp file is gone
    $_FILES['import-files'] = [
        'error' => \UPLOAD_ERR_OK,
        'name' => 'reviews.csv',
        'size' => 1,
        'tmp_name' => $path,
        'type' => 'text/csv',
    ];

    $command = new ProcessCsvFile(new Request(['date_format' => 'Y-m-d', 'delimiter' => ',']));
    $command->handle();

    expect($command->successful())->toBeFalse();
});

/*
 * handle() end to end, past the SAPI wall.
 *
 * The tests above drive process() because handle()'s first move — UploadedFile::isValid() —
 * asks is_uploaded_file(), which no CLI process can answer. These drive handle() itself by
 * overriding the two seams in subclasses: file() hands back the upload it would have got,
 * and the upload's isValid() answers everything EXCEPT the SAPI question. The mime check,
 * the processing and the failure paths are all real.
 */

function uploadPastSapiWall(string $contents, string $extension, string $name): UploadedFile
{
    $base = tempnam(sys_get_temp_dir(), 'glsr');
    $path = $base.$extension;
    file_put_contents($path, $contents);
    register_shutdown_function(function () use ($base, $path) {
        @unlink($base);
        @unlink($path);
    });

    return new class([
        'error' => \UPLOAD_ERR_OK,
        'name' => $name,
        'size' => strlen($contents),
        'tmp_name' => $path,
        'type' => 'text/csv',
    ]) extends UploadedFile {
        public function isValid(): bool
        {
            return \UPLOAD_ERR_OK === $this->getError(); // everything but is_uploaded_file()
        }
    };
}

function processCsvViaHandle(UploadedFile $upload): ProcessCsvFile
{
    $command = new class(new Request(['date_format' => 'Y-m-d', 'delimiter' => ',']), $upload) extends ProcessCsvFile {
        private UploadedFile $upload;

        public function __construct(Request $request, UploadedFile $upload)
        {
            parent::__construct($request);
            $this->upload = $upload;
        }

        protected function file(): UploadedFile
        {
            return $this->upload;
        }
    };
    $command->handle();

    return $command;
}

test('handle() accepts a valid upload and processes it', function () {
    $command = processCsvViaHandle(uploadPastSapiWall(csvFixture(), '.csv', 'reviews.csv'));

    expect($command->successful())->toBeTrue();
    expect($command->response()['total'])->toBe(2); // the two importable fixture rows
});

test('handle() refuses an upload that is not really a CSV', function () {
    // A JSON file renamed reviews.csv: the detected mime type is conclusive and wrong.
    $command = processCsvViaHandle(uploadPastSapiWall('{"not":"a csv"}', '.csv', 'reviews.csv'));

    expect($command->successful())->toBeFalse();
    expect(glsr(Notice::class)->get())->toContain('does not look like a valid CSV file');
});

test('handle() fails when the CSV cannot be processed', function () {
    // Valid upload, unusable content: the required columns are missing.
    $command = processCsvViaHandle(uploadPastSapiWall("title,content\nNo dates here,Nope\n", '.csv', 'reviews.csv'));

    expect($command->successful())->toBeFalse();
    expect(glsr(Notice::class)->get())->toContain('could not be imported');
});

test('a staged row whose review cannot be created is skipped, and counted as skipped', function () {
    // ReviewManager::create() answers false when wp_insert_post() refuses — a
    // filter, another plugin, a database mid-failure. The import must not stop
    // at the row, and must not count it as imported.
    processCsv(csvFixture());
    add_filter('wp_insert_post_empty_content', '__return_true'); // every insert now fails

    $import = new ImportReviews(new Request(['page' => 1, 'per_page' => 10]));
    $import->handle();

    expect($import->response()['imported'])->toBe(0)
        ->and($import->response()['skipped'])->toBe(2) // both staged rows, neither silently lost
        ->and($import->response()['failed'])->toBe(2)
        ->and($import->response()['duplicates'])->toBe(0);
});

test('a row the writer refuses is reported and the import abandoned', function () {
    // CannotInsertRecord on the temp-file writer in the wild is a failed disk write (root
    // ignores permissions here, so it cannot be staged for real); League's validator API
    // raises the same exception through the writer() seam.
    $command = new class(new Request(['date_format' => 'Y-m-d', 'delimiter' => ','])) extends ProcessCsvFile {
        protected function writer(string $filePath): GeminiLabs\League\Csv\Writer
        {
            $writer = parent::writer($filePath);
            $writer->addValidator(fn () => false, 'glsr-refused');
            return $writer;
        }
    };

    $ok = protectedMethod(ProcessCsvFile::class, 'process')->invoke($command, csvUpload(csvFixture()));

    expect($ok)->toBeFalse();
    expect(glsr(Notice::class)->get())->toContain('Unable to process a row in the CSV document');
});

test('a refused row holding markup is reported as text, and so are the errors a cleanup request carries', function () {
    $command = new class(new Request(['date_format' => 'Y-m-d', 'delimiter' => ','])) extends ProcessCsvFile {
        protected function writer(string $filePath): GeminiLabs\League\Csv\Writer
        {
            $writer = parent::writer($filePath);
            $writer->addValidator(fn (array $record) => 'date' === ($record[0] ?? null), 'glsr-refused'); // the header passes, the row is refused
            return $writer;
        }
    };
    $csv = "date,rating,title,content\n2024-01-15,5,<b>bold</b>,<script>alert(1)</script> fine\n";
    protectedMethod(ProcessCsvFile::class, 'process')->invoke($command, csvUpload($csv));
    $notice = glsr(Notice::class)->get();

    expect($notice)->toContain('Unable to process a row in the CSV document')
        ->toContain('&lt;b&gt;bold&lt;/b&gt;')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->not->toContain('<b>bold')
        ->not->toContain('<script>');

    glsr(Notice::class)->clear();
    $cleanup = new ImportReviewsCleanup(new Request(['duplicates' => 0, 'errors' => ['<img src=x onerror=alert(1)>', ['a' => '<b>list</b>']], 'failed' => 0, 'imported' => 1, 'skipped' => 2]));
    $cleanup->handle();
    $notice = glsr(Notice::class)->get();

    expect($notice)->toContain('&lt;img src=x onerror=alert(1)&gt;')
        ->not->toContain('<img')
        ->not->toContain('<b>list');
});

test('a value that starts with a formula sign or an apostrophe round-trips through the export and the import as typed', function () {
    $typed = ['content' => '=SUM(A1:A2) is a formula', 'name' => '-dash first', 'title' => "'quoted title"];
    createReview(array_merge($typed, ['rating' => 5, 'email' => 'round@example.org', 'date' => '2024-05-05 10:00:00']));
    $export = new ExportReviews(new Request());
    $writer = protectedMethod(ExportReviews::class, 'writer')->invoke($export);
    $records = iterator_to_array(protectedMethod(ExportReviews::class, 'fetchReviews')->invoke($export), false);
    $writer->insertOne(array_keys($records[0]));
    $writer->insertAll($records);
    $csv = $writer->toString();

    expect($csv)->toContain("'=SUM(A1:A2)")->toContain("'-dash first")->toContain("'quoted title")->not->toContain("''quoted title");

    purgeEverythingThisSuiteCreates();
    wp_set_current_user(createUser(['role' => 'administrator']));
    processCsv($csv, ['date_format' => 'Y-m-d H:i:s']);
    $import = new ImportReviews(new Request(['page' => 1, 'per_page' => 10]));
    $import->handle();
    $imported = glsr_get_reviews(['per_page' => 1, 'status' => 'all'])->reviews;

    expect($import->response()['imported'])->toBe(1)
        ->and($imported)->toHaveCount(1)
        ->and([$imported[0]->content, $imported[0]->author, $imported[0]->title])->toBe(array_values($typed));
});

test('a backslash in a review is text in the export and the import', function () {
    $titles = ['path C:\\', 'quoted \\"words\\" here', 'x\\",y,\\"', 'Plain'];
    foreach ($titles as $i => $title) {
        createReview(['content' => 'Content', 'date' => "2024-05-0".($i + 1).' 10:00:00', 'email' => "b{$i}@example.org", 'name' => 'Name', 'rating' => 5, 'title' => $title]);
    }
    $export = new ExportReviews(new Request());
    $writer = protectedMethod(ExportReviews::class, 'writer')->invoke($export);
    $records = iterator_to_array(protectedMethod(ExportReviews::class, 'fetchReviews')->invoke($export), false);
    $writer->insertOne(array_keys($records[0]));
    $writer->insertAll($records);
    $csv = $writer->toString();
    $rows = array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($csv))); // as a spreadsheet reads it

    expect(array_unique(array_map('count', $rows)))->toBe([count($records[0])])
        ->and(array_column(array_slice($rows, 1), array_search('title', $rows[0])))->toBe($titles);

    purgeEverythingThisSuiteCreates();
    wp_set_current_user(createUser(['role' => 'administrator']));
    processCsv($csv, ['date_format' => 'Y-m-d H:i:s']);
    $import = new ImportReviews(new Request(['page' => 1, 'per_page' => 10]));
    $import->handle();
    $imported = array_column(glsr_get_reviews(['order' => 'ASC', 'orderby' => 'date', 'per_page' => 10, 'status' => 'all'])->reviews, 'title');

    expect($import->response()['imported'])->toBe(4)
        ->and($imported)->toBe($titles);
});

/*
 * The dedupe lookup, batched — one query per chunk of a page instead of one per row —
 * the duplicate-row drop at staging, and the run lock that keeps a second import out
 * of the first one's temp file and staging table.
 */

test('two identical rows in one page import once', function () {
    // The batch lookup answers for the whole chunk before any row in it is created, so a twin
    // later in the chunk cannot learn about its sibling from the database — the live map in
    // importRecords() is what catches it. Staging drops these twins now, so the temp file is
    // written directly: ImportManager must hold on its own for a caller that skips stage 1.
    file_put_contents(
        glsr(ImportManager::class)->newTempFile(),
        "date,rating,title\n2024-01-15,5,Twin\n2024-01-15,5,Twin\n"
    );

    $result = glsr(ImportManager::class)->import(10, 0);

    expect($result['imported'])->toBe(1)
        ->and($result['skipped'])->toBe(1)
        ->and(importedReviewCount())->toBe(1);
});

test('a page issues one dedupe query per chunk, not one per row', function () {
    $rows = ['date,rating,title'];
    for ($i = 1; $i <= 20; ++$i) {
        $rows[] = sprintf('2024-01-%02d,5,Review %d', $i, $i);
    }
    file_put_contents(glsr(ImportManager::class)->newTempFile(), implode("\n", $rows)."\n");
    $dedupeQueries = 0;
    $filter = function (string $sql) use (&$dedupeQueries): string {
        // the dedupe lookup is the only _submitted_hash SELECT that joins posts to postmeta
        if (str_contains($sql, '_submitted_hash') && str_contains($sql, 'INNER JOIN')) {
            ++$dedupeQueries;
        }
        return $sql;
    };
    add_filter('query', $filter);
    $result = glsr(ImportManager::class)->import(50, 0);
    remove_filter('query', $filter);

    expect($result['imported'])->toBe(20)
        ->and($dedupeQueries)->toBe(1); // and not 20
});

test('a hash pointing at a deleted review re-imports it', function () {
    file_put_contents(
        glsr(ImportManager::class)->newTempFile(),
        "date,rating,title\n2024-01-15,5,Loved it\n"
    );
    glsr(ImportManager::class)->import(10, 0);
    $reviews = get_posts([
        'fields' => 'ids',
        'numberposts' => -1,
        'post_status' => 'any',
        'post_type' => glsr()->post_type,
    ]);
    wp_delete_post($reviews[0], true);

    $result = glsr(ImportManager::class)->import(10, 0);

    expect($result['imported'])->toBe(1)
        ->and(importedReviewCount())->toBe(1);

    // The lookup joins posts, so a force-deleted review is never found. A review post whose
    // ratings row is gone IS found, and Review::isValid() rejects it, so the row imports again.
    $reviews = get_posts([
        'fields' => 'ids',
        'numberposts' => -1,
        'post_status' => 'any',
        'post_type' => glsr()->post_type,
    ]);
    glsr(Database::class)->dbQuery(
        glsr(Query::class)->sql('DELETE FROM table|ratings WHERE review_id = %d', $reviews[0])
    );
    glsr(Cache::class)->delete((string) $reviews[0], 'reviews'); // a new request starts with no cached review

    $result = glsr(ImportManager::class)->import(10, 0);

    expect($result['imported'])->toBe(1)
        ->and($result['duplicates'])->toBe(0)
        ->and(importedReviewCount())->toBe(2);
});

test('a hash pointing at a trashed review is a duplicate, not a re-import', function () {
    // The support case: the owner trashes the reviews and re-imports the file that made them.
    // Trashing changes post_status and nothing the lookup reads: importedReviewIds() has no
    // status clause, Query::queryReviews() has none, and the ratings row lives until the post is
    // deleted for good (ReviewController::onDeletePost). The trashed review still matches its
    // hash and is still valid, so the row is skipped, and counted as a duplicate.
    file_put_contents(
        glsr(ImportManager::class)->newTempFile(),
        "date,rating,title\n2024-01-15,5,Loved it\n"
    );
    glsr(ImportManager::class)->import(10, 0);
    $reviews = get_posts([
        'fields' => 'ids',
        'numberposts' => -1,
        'post_status' => 'any',
        'post_type' => glsr()->post_type,
    ]);
    wp_trash_post($reviews[0]);

    $result = glsr(ImportManager::class)->import(10, 0);

    // 'any' leaves out the Trash (an internal status), so importedReviewCount() cannot see the
    // review; the Trash is counted directly.
    expect($result['imported'])->toBe(0)
        ->and($result['skipped'])->toBe(1)
        ->and($result['duplicates'])->toBe(1)
        ->and($result['failed'])->toBe(0)
        ->and((int) wp_count_posts(glsr()->post_type)->trash)->toBe(1)
        ->and(importedReviewCount())->toBe(0);
});

test('a duplicate row is dropped at staging, and counted', function () {
    $csv = "date,rating,title\n2024-01-15,5,Twin\n2024-02-20,3,Single\n2024-01-15,5,Twin\n";

    $command = processCsv($csv);

    expect($command->response()['total'])->toBe(2)
        ->and($command->response()['skipped'])->toBe(1)
        ->and($command->response()['errors'])->toHaveKey('duplicate');

    // and stage 2 finds exactly the rows stage 1 counted
    (new ImportReviews(new Request(['page' => 1, 'per_page' => 10])))->handle();
    expect(importedReviewCount())->toBe(2);
});

test('a duplicate split across pages imports once', function () {
    // Two twins far enough apart to land in different pages: before staging deduped them, two
    // overlapping page requests could both miss the lookup and both create (the JS runs four
    // pages at a time, and nothing serialises them). The twin never reaches a page now.
    $csv = "date,rating,title\n2024-01-15,5,Twin\n2024-02-20,3,Single\n2024-01-15,5,Twin\n";
    processCsv($csv);

    (new ImportReviews(new Request(['page' => 1, 'per_page' => 1])))->handle();
    (new ImportReviews(new Request(['page' => 2, 'per_page' => 1])))->handle();
    (new ImportReviews(new Request(['page' => 3, 'per_page' => 1])))->handle();

    expect(importedReviewCount())->toBe(2);
});

test('stage 1 refuses while another import runs', function () {
    glsr(ImportManager::class)->lock();

    $command = processCsvViaHandle(uploadPastSapiWall(csvFixture(), '.csv', 'reviews.csv'));

    expect($command->successful())->toBeFalse();
    expect(glsr(Notice::class)->get())->toContain('Another import is already running');
});

test('an import page request re-arms the lock', function () {
    // The lock expires in LOCK_EXPIRATION seconds; every page request pushes it forward, so it
    // lapses only when a run dies between requests (a closed tab, a crashed worker).
    file_put_contents(
        glsr(ImportManager::class)->newTempFile(),
        "date,rating,title\n2024-01-15,5,Loved it\n"
    );
    expect(glsr(ImportManager::class)->locked())->toBeFalse();

    glsr(ImportManager::class)->import(10, 0);

    expect(glsr(ImportManager::class)->locked())->toBeTrue();
});

test('cleanup releases the lock even when nothing was imported', function () {
    glsr(ImportManager::class)->lock();

    (new ImportReviewsCleanup(new Request(['imported' => 0, 'skipped' => 4])))->handle();

    expect(glsr(ImportManager::class)->locked())->toBeFalse();
});

test('the cleanup notice says why entries were skipped, and where the Trash is', function () {
    // The support case from the notice's side: every row matched a review in the Trash, and the
    // notice said only "0 reviews were imported. 49 entries were skipped." with nothing to
    // expand. wp_count_posts() reads the posts table only, so a bare trashed post is enough.
    createPost(['post_status' => 'trash', 'post_type' => glsr()->post_type]);

    $cleanup = new ImportReviewsCleanup(new Request(['duplicates' => 1, 'imported' => 0, 'skipped' => 1]));
    $cleanup->handle();

    expect($cleanup->response()['notices'])
        ->toContain('0 reviews were imported')
        ->toContain('1 entry was skipped')
        ->toContain('Show more details')
        ->toContain('1 entry was skipped because a review with the same details already exists.')
        ->toContain('A review in the Trash also counts as an existing review.')
        ->toContain('1 review is in the')
        ->toContain('post_status=trash'); // the builder escapes the &, so never the whole href
});

test('the Trash count is left out of the notice when the Trash is empty', function () {
    $cleanup = new ImportReviewsCleanup(new Request(['duplicates' => 2, 'imported' => 0, 'skipped' => 2]));
    $cleanup->handle();

    expect($cleanup->response()['notices'])
        ->toContain('2 entries were skipped because a review with the same details already exists.')
        ->toContain('A review in the Trash also counts as an existing review.')
        ->not->toContain('post_status=trash');
});

test('the cleanup notice points a failed entry at the Console', function () {
    $cleanup = new ImportReviewsCleanup(new Request(['failed' => 3, 'imported' => 1, 'skipped' => 3]));
    $cleanup->handle();

    expect($cleanup->response()['notices'])
        ->toContain('3 entries could not be saved as reviews.')
        ->toContain('Check the')
        ->toContain('tab=console')
        ->not->toContain('already exists');
});

test('a failed stage 1 releases the lock', function () {
    // The required columns are missing, so process() fails after the lock was taken.
    $command = processCsvViaHandle(uploadPastSapiWall("title,content\nNo dates here,Nope\n", '.csv', 'reviews.csv'));

    expect($command->successful())->toBeFalse();
    expect(glsr(ImportManager::class)->locked())->toBeFalse();
});

test('a row that submits nothing is skipped instead of imported', function () {
    // The duplicate check keys on md5 of the submitted values, so a row that submits nothing
    // hashes to the same constant as every other empty one and has no identity to dedupe on.
    // Importing it would add an empty review on every run — the one thing this pass exists to
    // stop. Empty values are dropped and guarded keys are never submitted values, so a row
    // holding only an IP address submits nothing.
    file_put_contents(glsr(ImportManager::class)->newTempFile(), "date,rating,ip_address\n2024-01-15,5,127.0.0.1\n,,127.0.0.2\n");

    $result = glsr(ImportManager::class)->import(10, 0);

    expect($result['imported'])->toBe(1)
        ->and($result['skipped'])->toBe(1)
        ->and($result['duplicates'])->toBe(0) // skipped only: it has no hash to be a twin of,
        ->and($result['failed'])->toBe(0) // and nothing was logged for the Console to explain
        ->and(importedReviewCount())->toBe(1);
});

/*
 * The lookup itself: the chunk boundary, and the single-hash entry point the
 * batching left behind.
 */

test('a page longer than one lookup chunk flushes the buffer as it fills', function () {
    // LOOKUP_CHUNK bounds how many records are buffered before the batched lookup runs. A page
    // longer than one chunk has to flush mid-loop; flushing only the remainder at the end would
    // hold the whole page in memory, which is the thing the chunk exists to prevent. The titles
    // differ so every row hashes differently and none is skipped as a twin.
    $rows = ['date,rating,title'];
    for ($i = 1; $i <= ImportManager::LOOKUP_CHUNK + 5; ++$i) {
        $rows[] = sprintf('2024-01-15,5,Review %d', $i);
    }
    file_put_contents(glsr(ImportManager::class)->newTempFile(), implode("\n", $rows)."\n");
    $dedupeQueries = 0;
    $filter = function (string $sql) use (&$dedupeQueries): string {
        if (str_contains($sql, '_submitted_hash') && str_contains($sql, 'INNER JOIN')) {
            ++$dedupeQueries;
        }
        return $sql;
    };
    add_filter('query', $filter);
    $result = glsr(ImportManager::class)->import(ImportManager::LOOKUP_CHUNK + 10, 0);
    remove_filter('query', $filter);

    expect($result['imported'])->toBe(ImportManager::LOOKUP_CHUNK + 5)
        ->and($dedupeQueries)->toBe(2); // the full chunk, then the remainder
});

test('the single-hash lookup answers with the review it matches, or with nothing', function () {
    // importedReview() is the public single-hash entry point. The importer goes through the
    // batched importedReviewIds() since the batching landed, so nothing in the plugin calls
    // this any more and it is pinned here instead.
    file_put_contents(glsr(ImportManager::class)->newTempFile(), "date,rating,title\n2024-01-15,5,Loved it\n");
    glsr(ImportManager::class)->import(10, 0);
    $reviewId = get_posts([
        'fields' => 'ids',
        'numberposts' => 1,
        'post_status' => 'any',
        'post_type' => glsr()->post_type,
    ])[0];
    $hash = get_post_meta($reviewId, '_submitted_hash', true);

    expect(glsr(ImportManager::class)->importedReview($hash)?->ID)->toBe($reviewId)
        ->and(glsr(ImportManager::class)->importedReview(md5('no review carries this')))->toBeNull();
});

test('a hash on a post with no review data answers with nothing', function () {
    // The state the Repair Review Relations tool exists for: the post survived, its row in the
    // ratings table did not. isValid() fails on the missing rating, so there is no review to
    // match and the row imports again rather than being skipped as a duplicate of a husk.
    global $wpdb;
    file_put_contents(glsr(ImportManager::class)->newTempFile(), "date,rating,title\n2024-01-15,5,Loved it\n");
    glsr(ImportManager::class)->import(10, 0);
    $reviewId = get_posts([
        'fields' => 'ids',
        'numberposts' => 1,
        'post_status' => 'any',
        'post_type' => glsr()->post_type,
    ])[0];
    $hash = get_post_meta($reviewId, '_submitted_hash', true);
    $ratings = glsr(Tables::class)->table('ratings');
    $wpdb->query($wpdb->prepare("DELETE FROM {$ratings} WHERE review_id = %d", $reviewId));
    wp_cache_flush(); // the review is cached from the import that created it

    expect(glsr(ImportManager::class)->importedReview($hash))->toBeNull();
});

test('the batched lookup asks nothing when there is nothing to look up', function () {
    // Every record in a chunk can be skipped before the lookup (a row that submits nothing),
    // which leaves the hash list empty. That must not become an IN () with no values.
    $queries = 0;
    $filter = function (string $sql) use (&$queries): string {
        if (str_contains($sql, '_submitted_hash') && str_contains($sql, 'INNER JOIN')) {
            ++$queries;
        }
        return $sql;
    };
    add_filter('query', $filter);
    $reviewIds = glsr(ImportManager::class)->importedReviewIds([]);
    remove_filter('query', $filter);

    expect($reviewIds)->toBe([])
        ->and($queries)->toBe(0);
});

test('a hostile csv row becomes a review of text, encoded for a page', function () {
    $hostile = '<img src=x onerror=alert(1)>x &lt;b&gt; <a href="javascript:alert(1)">l</a> <script>alert(2)</script> & I <3 it';
    $rows = [
        ['date', 'rating', 'title', 'content', 'name', 'email'],
        ['2024-01-15', '5', $hostile, $hostile, 'Alice <img src=x onerror=alert(1)>', 'alice@example.org'],
    ];
    processCsv(implode("\n", array_map(fn ($row) => implode(',', array_map(fn ($cell) => '"'.str_replace('"', '""', $cell).'"', $row)), $rows))."\n");
    (new ImportReviews(new Request(['page' => 1, 'per_page' => 10])))->handle();

    $review = glsr_get_reviews(['display' => 1])->reviews[0] ?? null;
    expect($review)->not->toBeNull()
        ->and($review->content)->toBe('x &lt;b&gt; l &amp; I &lt;3 it') // a tag typed as entities is text, a script goes with its words
        ->and($review->title)->toBe('x &lt;b&gt; l &amp; I &lt;3 it')
        ->and($review->author)->toBe('Alice')
        ->and(do_shortcode('[site_review post_id="'.$review->ID.'"]'))->not->toContain('<img src=x');
});


/*
 * The rows to fix: what each stage returns for the download and the notice's link to it.
 */

function decodedRows(string $encoded): array
{
    return array_map(fn ($line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(base64_decode($encoded))));
}

test('stage 1 returns the rows that can be fixed as the file wrote them and not a duplicate row', function () {
    $long = "'=".str_repeat('t', 250); // 251 characters without the escape
    $rows = [
        'date,rating,title',
        '15/01/2024,5,Twin',
        'the fifteenth,4,Bad date',
        '01/03/2024,9,Bad rating',
        "02/03/2024,4,{$long}",
        '15/01/2024,5,Twin',
    ];
    $response = processCsv(implode("\n", $rows)."\n", ['date_format' => 'd/m/Y'])->response();

    expect($response['total'])->toBe(1)
        ->and($response['skipped'])->toBe(4)
        ->and($response['fixable'])->toBe(3)
        ->and(decodedRows($response['header']))->toBe([['date', 'rating', 'title']])
        ->and(decodedRows($response['rows']))->toBe([
            ['the fifteenth', '4', 'Bad date'],
            ['01/03/2024', '9', 'Bad rating'],
            ['02/03/2024', '4', $long],
        ]);
});

test('stage 1 returns no rows when every skipped row is a duplicate', function () {
    $response = processCsv("date,rating,title\n2024-01-15,5,Twin\n2024-01-15,5,Twin\n")->response();

    expect($response['skipped'])->toBe(1)
        ->and($response['fixable'])->toBe(0)
        ->and($response['rows'])->toBe('');
});

test('stage 2 returns a row whose review could not be created with its date and its formula as the file wrote them', function () {
    processCsv("date,rating,title\n15/01/2024,5,'=Loved it\n", ['date_format' => 'd/m/Y']);
    add_filter('wp_insert_post_empty_content', '__return_true'); // every insert now fails
    $import = new ImportReviews(new Request(['date_format' => 'd/m/Y', 'page' => 1, 'per_page' => 10]));
    $import->handle();
    remove_filter('wp_insert_post_empty_content', '__return_true');

    expect($import->response()['failed'])->toBe(1)
        ->and($import->response()['fixable'])->toBe(1)
        ->and(decodedRows($import->response()['rows']))->toBe([['15/01/2024', '5', "'=Loved it"]]);
});

test('stage 2 returns no row for a review that already exists or for a row that submits nothing', function () {
    $csv = "date,rating,title,ip_address\n2024-01-15 00:00:00,5,Loved it,\n,,,127.0.0.2\n";
    file_put_contents(glsr(ImportManager::class)->tempFilePath(), $csv);
    glsr(ImportManager::class)->import(10, 0);
    $import = new ImportReviews(new Request(['page' => 1, 'per_page' => 10]));
    $import->handle();

    expect($import->response()['duplicates'])->toBe(1)
        ->and($import->response()['skipped'])->toBe(2)
        ->and($import->response()['fixable'])->toBe(0)
        ->and($import->response()['rows'])->toBe('');
});

test('the cleanup notice links to the rows to fix when there are some', function () {
    $cleanup = new ImportReviewsCleanup(new Request(['fixable' => 2, 'imported' => 1, 'skipped' => 3]));
    $cleanup->handle();

    expect($cleanup->response()['notices'])
        ->toContain('3 entries were skipped. 2 rows need fixing. <a')
        ->toContain('data-import-rows')
        ->toContain('href="#"')
        ->toContain('Download the rows to fix</a> then correct them and import that file.');

    glsr(Notice::class)->clear();
    $cleanup = new ImportReviewsCleanup(new Request(['fixable' => 1, 'imported' => 1, 'skipped' => 1]));
    $cleanup->handle();

    expect($cleanup->response()['notices'])
        ->toContain('1 row needs fixing.')
        ->toContain('Download the row to fix</a> then correct it and import that file.');

    glsr(Notice::class)->clear();
    $cleanup = new ImportReviewsCleanup(new Request(['duplicates' => 1, 'imported' => 1, 'skipped' => 1]));
    $cleanup->handle();

    expect($cleanup->response()['notices'])->not->toContain('data-import-rows');
});

/*
 * The file's encoding: UTF-8, UTF-8 with bad rows or another encoding that File Encoding lists.
 */

function frenchCsv(): string
{
    return "date,rating,title,content,name\n2024-01-15,5,Très bon café,J’adore ce café à 5 €,Renée\n";
}

function importedTitles(): array
{
    (new ImportReviews(new Request(['page' => 1, 'per_page' => 10])))->handle();
    return array_column(glsr_get_reviews(['order' => 'ASC', 'orderby' => 'date', 'per_page' => 10, 'status' => 'all'])->reviews, 'title');
}

function noticeText(): string
{
    // WordPress 7.2 writes an apostrophe as &#39; and WordPress 7.1 as &#039;
    return html_entity_decode(glsr(Notice::class)->get(), ENT_QUOTES);
}

test('a UTF-8 file is read as UTF-8 whatever File Encoding is picked', function (string $encoding) {
    $command = processCsv(frenchCsv(), ['encoding' => $encoding]);

    expect($command->response()['total'])->toBe(1)
        ->and(glsr(Notice::class)->get())->toBe('')
        ->and(importedTitles())->toBe(['Très bon café']);
})->with(['', 'UTF-8', 'WINDOWS-1251']);

test('Unicode (UTF-8) reads a UTF-16 file and refuses a file in another encoding as Detect automatically does', function () {
    $utf16 = processCsv("\xFF\xFE".mb_convert_encoding(frenchCsv(), 'UTF-16LE', 'UTF-8'), ['encoding' => 'UTF-8']);

    expect($utf16->response()['total'])->toBe(1)
        ->and(glsr(Notice::class)->get())->toBe('');

    processCsv(iconv('UTF-8', 'WINDOWS-1252', frenchCsv()), ['encoding' => 'UTF-8']);

    expect(noticeText())->toContain("This file isn't saved as UTF-8");
});

test('a file in another encoding is refused with Detect automatically before any row is staged', function () {
    $command = processCsv(iconv('UTF-8', 'WINDOWS-1252', frenchCsv()));

    expect($command->response()['total'])->toBe(0)
        ->and(noticeText())
            ->toContain("This file isn't saved as UTF-8")
            ->toContain("Choose the file's language under File Encoding")
            ->not->toContain('Does the CSV file include all required columns?')
        ->and(is_file(glsr(ImportManager::class)->tempFilePath()))->toBeFalse();
});

test('an encoding the dropdown does not list is read as Detect automatically', function () {
    processCsv(iconv('UTF-8', 'WINDOWS-1252', frenchCsv()), ['encoding' => 'ISO-8859-1']);

    expect(noticeText())->toContain("This file isn't saved as UTF-8");
});

test('a file in the picked encoding is converted', function (string $encoding, string $csv, array $expected) {
    $command = processCsv(iconv('UTF-8', $encoding, $csv), ['encoding' => $encoding]);
    (new ImportReviews(new Request(['page' => 1, 'per_page' => 10])))->handle();
    $review = glsr_get_reviews(['per_page' => 1, 'status' => 'all'])->reviews[0];

    expect($command->response()['total'])->toBe(1)
        ->and(glsr(Notice::class)->get())->toBe('')
        ->and([$review->content, $review->author, $review->title])->toBe($expected);
})->with([
    'Western European' => ['WINDOWS-1252', "date,rating,title,content,name\n2024-01-15,5,Très bon café,J’adore ce café à 5 €,Renée\n", ['J’adore ce café à 5 €', 'Renée', 'Très bon café']],
    'Central European' => ['WINDOWS-1250', "date,rating,title,content,name\n2024-01-15,5,Świetna obsługa,Polecam każdemu wróżkę,Łucja\n", ['Polecam każdemu wróżkę', 'Łucja', 'Świetna obsługa']],
    'Japanese' => ['CP932', "date,rating,title,content,name\n2024-01-15,5,素晴らしい,また来ます,花子\n", ['また来ます', '花子', '素晴らしい']],
]);

test('the column names of a file in the picked encoding are converted', function () {
    $csv = iconv('UTF-8', 'WINDOWS-1252', "date,rating,title,città\n2024-01-15,5,Très bon café,Forlì\n");
    $response = processCsv($csv, ['encoding' => 'WINDOWS-1252'])->response();

    expect($response['total'])->toBe(1)
        ->and(decodedRows($response['header']))->toBe([['date', 'rating', 'title', 'città']]);
});

test('a file that does not match the picked encoding is refused whole', function () {
    $csv = iconv('UTF-8', 'WINDOWS-1252', "date,rating,title\n2024-01-15,5,Très bon\n")."2024-01-16,5,caf\xE9 a\x81b\n"; // Windows-1252 has no 0x81
    processCsv($csv, ['encoding' => 'WINDOWS-1252']);

    expect(noticeText())
            ->toContain('This file doesn\'t match "Western European (Windows-1252)".')
            ->toContain('Choose a different File Encoding')
        ->and(is_file(glsr(ImportManager::class)->tempFilePath()))->toBeFalse();
});

test('a row with invalid characters in a UTF-8 file is skipped and returned with its bytes whatever File Encoding is picked', function (string $encoding) {
    $bad = "caf\xE9"; // é as Windows-1252
    $csv = "date,rating,title,name\n2024-01-15,5,Très bon café,Renée\n2024-01-16,4,{$bad},{$bad}\n2024-01-17,3,Señor,José\n";
    $response = processCsv($csv, ['encoding' => $encoding])->response();

    expect($response['total'])->toBe(2)
        ->and($response['skipped'])->toBe(1)
        ->and($response['fixable'])->toBe(1)
        ->and($response['errors'])->toBe([
            'title_encoding' => 'Invalid characters in the "title" column',
            'name_encoding' => 'Invalid characters in the "name" column',
        ])
        ->and(base64_decode($response['rows']))->toBe("2024-01-16,4,{$bad},{$bad}\n")
        ->and(importedTitles())->toBe(['Très bon café', 'Señor']);
})->with(['', 'WINDOWS-1252']);

test('a file is UTF-8 only when more of its values with a letter outside ASCII are valid than not', function (int $valid, int $invalid, bool $expected) {
    $rows = array_merge(
        ['date,rating,title'],
        array_fill(0, $valid, '2024-01-15,5,café'),
        array_fill(0, $invalid, "2024-01-15,5,caf\xE9"),
    );
    file_put_contents($path = tempnam(sys_get_temp_dir(), 'glsr'), implode("\n", $rows)."\n");
    $command = new ProcessCsvFile(new Request(['date_format' => 'Y-m-d', 'delimiter' => ',']));
    $reader = protectedMethod(ProcessCsvFile::class, 'reader')->invoke($command, $path);
    $isUtf8 = protectedMethod(ProcessCsvFile::class, 'isUtf8')->invoke($command, $reader);
    unlink($path);

    expect($isUtf8)->toBe($expected);
})->with([
    'no invalid value' => [1, 0, true],
    'no value outside ASCII' => [0, 0, true],
    'more valid' => [2, 1, true],
    'as many invalid' => [1, 1, false],
    'more invalid' => [1, 2, false],
]);
