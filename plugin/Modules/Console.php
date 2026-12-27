<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Modules\Diagnostics\Backtrace;
use GeminiLabs\SiteReviews\Modules\Diagnostics\CodeOrigin;
use GeminiLabs\SiteReviews\Modules\Diagnostics\Dump;

/**
 * @method static debug($message, $context = [])
 * @method static info($message, $context = [])
 * @method static notice($message, $context = [])
 * @method static warning($message, $context = [])
 * @method static error($message, $context = [])
 * @method static critical($message, $context = [])
 * @method static alert($message, $context = [])
 * @method static emergency($message, $context = [])
 */
class Console
{
    public const DEBUG = 0;      // detailed debug information
    public const INFO = 1;       // interesting events
    public const NOTICE = 2;     // normal but significant events
    public const WARNING = 4;    // exceptional occurrences that are not errors
    public const ERROR = 8;      // runtime errors that can wait
    public const CRITICAL = 16;  // critical conditions
    public const ALERT = 32;     // action must be taken immediately
    public const EMERGENCY = 64; // system is unusable

    /** The tag on an entry triggered outside the plugin by a code snippet. */
    public const CODE_SNIPPET = 'CODE SNIPPET';

    public const LOG_LEVEL_KEY = 'glsr_console_level';
    public const LOG_ONCE_KEY = 'glsr_log_once';

    protected $file;
    protected $log;

    /** @var array{file: string, line: int}|array{} */
    protected array $origin = [];

    public function __construct()
    {
        $this->setLogFile();
        $this->reset();
    }

    public function __call(string $method, $args)
    {
        $constant = strtoupper($method);
        $instance = new \ReflectionClass($this);
        if ($instance->hasConstant($constant)) {
            $args = Arr::prepend($args, $instance->getConstant($constant));
            return call_user_func_array([$this, 'log'], array_slice($args, 0, 3));
        }
        throw new \BadMethodCallException("Method [$method] does not exist.");
    }

    public function __toString(): string
    {
        return $this->get();
    }

    public function clear(): void
    {
        $this->log = '';
        file_put_contents($this->file, $this->log);
    }

    public function get(): string
    {
        return esc_html(
            Helper::ifEmpty($this->log, _x('Console is empty', 'admin-text', 'site-reviews'))
        );
    }

    public function getRaw(): string
    {
        // @phpstan-ignore siteReviews.decodedText (the log, read as text)
        return wp_specialchars_decode($this->get(), \ENT_QUOTES);
    }

    public function getLevel(): int
    {
        if (glsr(OptionManager::class)->get('settings.advanced.debug', 'no', 'bool')) {
            return static::DEBUG;
        }
        return $this->getSavedLevel();
    }

    public function getLevels(): array
    {
        $constants = (new \ReflectionClass(__CLASS__))->getConstants();
        return array_map('strtolower', array_flip($constants));
    }

    /**
     * The level chosen on the Tools > Console page.
     */
    public function getSavedLevel(): int
    {
        $level = Cast::toInt(get_option(static::LOG_LEVEL_KEY, static::INFO));
        $levels = [
            static::ALERT, static::CRITICAL, static::EMERGENCY,
            static::ERROR, static::INFO, static::NOTICE, static::WARNING,
        ];
        if (in_array($level, $levels)) {
            return $level;
        }
        return static::INFO;
    }

    public function humanLevel(): string
    {
        $level = $this->getSavedLevel();
        $name = strtoupper(Arr::get($this->getLevels(), $level, 'unknown'));
        if (static::DEBUG === $this->getLevel()) {
            return sprintf('%s (%d, debug enabled)', $name, $level);
        }
        return sprintf('%s (%d)', $name, $level);
    }

    public function humanSize(): string
    {
        return Str::replaceLast(' B', ' bytes', Cast::toString(size_format($this->size())));
    }

    /**
     * @param mixed $message
     *
     * @return static
     */
    public function log(int $level, $message, array $context = [], string $backtraceLine = '')
    {
        if (empty($backtraceLine)) {
            $backtraceLine = glsr(Backtrace::class)->line();
        }
        $origin = $this->origin;
        $this->origin = [];
        if (!$this->canLogEntry($level, $backtraceLine)) {
            return $this;
        }
        if (is_string($message)) {
            $message = $this->interpolate($message, $context);
        }
        $frames = debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS, 50);
        if (empty($origin)) {
            $origin = glsr(CodeOrigin::class)->fromBacktrace($frames);
        }
        $backtraceLine = glsr(Backtrace::class)->normalizeLine($backtraceLine);
        if (!empty($origin)) {
            $places = [static::CODE_SNIPPET, "{$origin['file']}:{$origin['line']}"];
            $caller = glsr(Backtrace::class)->caller($frames);
            if (!empty($caller) && $caller['file'] !== $origin['file']) {
                $places[] = "{$caller['file']}:{$caller['line']}";
            }
            $backtraceLine = implode('] [', array_map([glsr(Backtrace::class), 'normalizeLine'], $places));
        }
        $levelName = Arr::get($this->getLevels(), $level, 'unknown');
        $entry = $this->buildLogEntry(
            $levelName,
            glsr(Dump::class)->dump($message),
            $backtraceLine
        );
        file_put_contents($this->file, $entry.\PHP_EOL, \FILE_APPEND | \LOCK_EX);
        apply_filters('console', $message, $levelName, $backtraceLine); // show in the Blackbar plugin
        $this->reset();
        return $this;
    }

    public function logOnce(): void
    {
        $once = glsr()->retrieveAs('array', static::LOG_ONCE_KEY);
        $levels = $this->getLevels();
        foreach ($once as $entry) {
            $levelName = Arr::get($entry, 'level');
            if (in_array($levelName, $levels)) {
                $level = Arr::getAs('int', array_flip($levels), $levelName);
                $message = Arr::get($entry, 'message');
                $backtraceLine = Arr::get($entry, 'backtrace');
                $this->log($level, $message, [], $backtraceLine);
            }
        }
        glsr()->store(static::LOG_ONCE_KEY, []);
    }

    /**
     * @param mixed $data
     */
    public function once(string $levelName, string $handle, $data): void
    {
        $once = glsr()->retrieveAs('array', static::LOG_ONCE_KEY);
        $filtered = array_filter($once, function ($entry) use ($levelName, $handle) {
            return Arr::get($entry, 'level') === $levelName
                && Arr::get($entry, 'handle') === $handle;
        });
        if (empty($filtered)) {
            $once[] = [
                'backtrace' => glsr(Backtrace::class)->lineFromData($data),
                'handle' => $handle,
                'level' => $levelName,
                'message' => '[RECURRING] '.$this->getMessageFromData($data),
            ];
            glsr()->store(static::LOG_ONCE_KEY, $once);
        }
    }

    /**
     * @param \Throwable|callable|mixed $source
     *
     * @return static
     */
    public function origin($source)
    {
        $this->origin = $source instanceof \Throwable
            ? glsr(CodeOrigin::class)->fromThrowable($source)
            : glsr(CodeOrigin::class)->fromCallback($source);
        return $this;
    }

    public function size(): int
    {
        return file_exists($this->file)
            ? filesize($this->file)
            : 0;
    }

    protected function buildLogEntry(string $levelName, string $message, string $backtraceLine = ''): string
    {
        return sprintf('[%s] %s [%s] %s',
            current_time('mysql'),
            strtoupper($levelName),
            $backtraceLine,
            esc_html($message)
        );
    }

    protected function canLogEntry(int $level, string $backtraceLine): bool
    {
        $levelExists = array_key_exists($level, $this->getLevels());
        if (!Str::contains($backtraceLine, [glsr()->path(), 'GeminiLabs\SiteReviews'])) {
            return $levelExists; // log every level outside of the plugin
        }
        return $levelExists && $level >= $this->getLevel();
    }

    /**
     * @param mixed|\Throwable $data
     */
    protected function getMessageFromData($data): string
    {
        return ($data instanceof \Throwable)
            ? $this->normalizeThrowableMessage($data->getMessage())
            : glsr(Dump::class)->dump($data);
    }

    /**
     * The message with its placeholders replaced by the context values.
     */
    protected function interpolate(string $message, array $context = []): string
    {
        $context = Arr::consolidate($context);
        if (empty($context)) {
            return $message;
        }
        $replace = [];
        foreach ($context as $key => $value) {
            $replace['{'.$key.'}'] = $this->normalizeValue($value);
        }
        return strtr($message, $replace);
    }

    protected function normalizeThrowableMessage(string $message): string
    {
        $calledIn = strpos($message, ', called in');
        return false !== $calledIn
            ? substr($message, 0, $calledIn)
            : $message;
    }

    /**
     * @param mixed $value
     */
    protected function normalizeValue($value): string
    {
        if ($value instanceof \DateTime) {
            $value = $value->format('Y-m-d H:i:s');
        } elseif (!is_scalar($value)) {
            $value = wp_json_encode($value);
        }
        return Cast::toString($value);
    }

    protected function reset(): void
    {
        if ($this->size() <= wp_convert_hr_to_bytes('512kb')) {
            return;
        }
        $this->clear();
        file_put_contents($this->file,
            $this->buildLogEntry(static::NOTICE,
                _x('Console was automatically cleared (512KB maximum size)', 'admin-text', 'site-reviews')
            )
        );
    }

    protected function setLogFile(): void
    {
        $uploads = wp_upload_dir();
        if (!file_exists($uploads['basedir'])) {
            $uploads = wp_upload_dir(null, true, true); // refresh the cached uploads path
        }
        $base = trailingslashit($uploads['basedir'].'/'.glsr()->id);
        $this->file = $base.'logs/'.sanitize_file_name('console-'.Str::hash(glsr()->id).'.log');
        $files = [
            $base.'index.php' => '<?php',
            $base.'logs/.htaccess' => 'deny from all',
            $base.'logs/index.php' => '<?php',
            $this->file => '',
        ];
        foreach ($files as $file => $contents) {
            if (wp_mkdir_p(dirname($file)) && !file_exists($file)) {
                file_put_contents($file, $contents);
            }
        }
        $this->log = file_get_contents($this->file);
    }
}
