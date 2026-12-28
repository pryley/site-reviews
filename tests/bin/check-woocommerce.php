<?php

/**
 * Check that a copy of WooCommerce still has what the WooCommerce integration uses.
 *
 *     php tests/bin/check-woocommerce.php [woocommerce folder] [manifest]
 *
 * The folder defaults to the WooCommerce beside the plugin, as in the wp-env instance of
 * `make check:woocommerce`, and the manifest to tests/bin/woocommerce-manifest.php. It
 * exits 1 when an entry is gone or deprecated and 2 when it cannot run.
 */
class WooCommerceCheck
{
    /** @var string[] */
    protected const PHP_FOLDERS = ['includes', 'src', 'templates'];

    /** @var string[] */
    protected const TEXT_EXTENSIONS = ['css', 'html', 'js', 'json', 'php'];

    /** @var string[] */
    protected const TEXT_FOLDERS = ['assets', 'includes', 'src', 'templates'];

    /**
     * @var array<string, array{
     *     methods: string[],
     *     parent: string, // empty when the class extends nothing
     * }>
     */
    protected array $classes;

    protected string $folder;

    /** @var array<string, array<int|string, mixed>> */
    protected array $manifest;

    /** @var array<string, array<string, string>> */
    protected array $sources = [];

    /**
     * @param string[] $argv
     */
    public function __construct(array $argv)
    {
        $this->folder = rtrim($argv[1] ?? $this->defaultFolder(), '/');
        $manifest = $argv[2] ?? __DIR__.'/woocommerce-manifest.php';
        if (!is_file("{$this->folder}/woocommerce.php")) {
            $this->fail("WooCommerce was not found in [{$this->folder}].");
        }
        if (!is_file($manifest)) {
            $this->fail("The manifest [{$manifest}] does not exist.");
        }
        $this->manifest = require $manifest;
    }

    public function run(): int
    {
        ini_set('memory_limit', '-1');
        $problems = [];
        $total = 0;
        foreach ($this->manifest as $section => $entries) {
            $method = 'check'.ucfirst($section);
            if (!method_exists($this, $method)) {
                $this->fail("The manifest has an unknown section [{$section}].");
            }
            foreach ($this->$method($entries) as $entry => $status) {
                ++$total;
                if ('' !== $status) {
                    $problems[] = sprintf('%-11s %-10s %s', $status, $section, $entry);
                }
            }
        }
        $version = $this->version();
        if (empty($problems)) {
            echo "All {$total} entries were found in WooCommerce {$version}.\n";
            return 0;
        }
        echo implode("\n", $problems)."\n";
        printf("%d of %d entries are gone or deprecated in WooCommerce %s.\n", count($problems), $total, $version);
        return 1;
    }

    /**
     * @param array<string, string[]> $entries
     *
     * @return array<string, string>
     */
    protected function checkClasses(array $entries): array
    {
        $results = [];
        foreach ($entries as $class => $methods) {
            $results[$class] = $this->status(array_key_exists($class, $this->classes()));
            foreach ($methods as $method) {
                $results["{$class}::{$method}()"] = $this->status($this->hasMethod($class, $method));
            }
        }
        return $results;
    }

    /**
     * @param string[] $entries
     *
     * @return array<string, string>
     */
    protected function checkFiles(array $entries): array
    {
        $results = [];
        foreach ($entries as $file) {
            $results[$file] = $this->status(is_file("{$this->folder}/{$file}"));
        }
        return $results;
    }

    /**
     * @param string[] $entries
     *
     * @return array<string, string>
     */
    protected function checkFunctions(array $entries): array
    {
        $results = [];
        foreach ($entries as $function) {
            $regex = '~\bfunction\s+'.preg_quote($function, '~').'\s*\(~';
            $results["{$function}()"] = $this->status($this->matches($regex, $this->sources('php')));
        }
        return $results;
    }

    /**
     * @param string[] $entries
     *
     * @return array<string, string>
     */
    protected function checkHooks(array $entries): array
    {
        $results = [];
        foreach ($entries as $hook) {
            $name = '\(\s*[\'"]'.preg_quote($hook, '~').'[\'"]';
            $fired = $this->matches('~\b(apply_filters|do_action)(_ref_array)?'.$name.'~', $this->sources('php'));
            $deprecated = $this->matches('~\b(apply_filters|do_action)_deprecated'.$name.'~', $this->sources('php'));
            $results[$hook] = $this->status($fired, $deprecated);
        }
        return $results;
    }

    /**
     * @param string[] $entries
     *
     * @return array<string, string>
     */
    protected function checkMarkup(array $entries): array
    {
        $results = array_fill_keys($entries, 'GONE');
        foreach ($this->sources('text') as $source) {
            foreach ($results as $needle => $status) {
                if ('' !== $status && str_contains($source, (string) $needle)) {
                    $results[$needle] = '';
                }
            }
        }
        return $results;
    }

    /**
     * @param string[] $entries
     *
     * @return array<string, string>
     */
    protected function checkOptions(array $entries): array
    {
        $results = [];
        foreach ($entries as $option) {
            $regex = '~[\'"]'.preg_quote($option, '~').'[\'"]~';
            $results[$option] = $this->status($this->matches($regex, $this->sources('php')));
        }
        return $results;
    }

    /**
     * @param array<string, string> $entries
     *
     * @return array<string, string>
     */
    protected function checkPatterns(array $entries): array
    {
        $results = [];
        $sources = array_filter(
            $this->sources('text'),
            fn ($path) => !str_ends_with($path, '.css') && !str_ends_with($path, '.js'), // skip minified files (they exhaust the regex engine)
            ARRAY_FILTER_USE_KEY
        );
        foreach ($entries as $label => $pattern) {
            $regex = '~'.str_replace(['"', ' '], ['[\'"]', '\s*'], $pattern).'~';
            if (false === @preg_match($regex, '')) {
                $this->fail("The pattern of [{$label}] is not a valid regex.");
            }
            $results[$label] = $this->status($this->matches($regex, $sources));
        }
        return $results;
    }

    /**
     * The classes WooCommerce declares, with the methods of their files.
     *
     * @return array<string, array{methods: string[], parent: string}>
     */
    protected function classes(): array
    {
        if (isset($this->classes)) {
            return $this->classes;
        }
        $this->classes = [];
        foreach ($this->sources('php') as $source) {
            if (!preg_match_all('~^\s*(?:abstract\s+|final\s+)?class\s+(\w+)(?:\s+extends\s+([\w\\\\]+))?~m', $source, $classes, PREG_SET_ORDER)) {
                continue;
            }
            preg_match('~^namespace\s+([\w\\\\]+);~m', $source, $namespace);
            preg_match_all('~\bfunction\s+&?(\w+)\s*\(~', $source, $methods);
            $prefix = isset($namespace[1]) ? $namespace[1].'\\' : '';
            $imports = $this->imports($source);
            foreach ($classes as $class) {
                $this->classes[$prefix.$class[1]] = [
                    'methods' => $methods[1],
                    'parent' => $this->parentName($class[2] ?? '', $prefix, $imports),
                ];
            }
        }
        return $this->classes;
    }

    protected function defaultFolder(): string
    {
        $plugins = dirname(__DIR__, 3);
        $found = glob("{$plugins}/woocommerce*/woocommerce.php") ?: [];
        return dirname($found[0] ?? "{$plugins}/woocommerce/woocommerce.php");
    }

    protected function fail(string $message): never
    {
        fwrite(STDERR, "{$message}\n");
        exit(2);
    }

    /**
     * Check if the class or a WooCommerce parent of it declares the method.
     */
    protected function hasMethod(string $class, string $method): bool
    {
        $classes = $this->classes();
        while (isset($classes[$class])) {
            if (in_array($method, $classes[$class]['methods'], true)) {
                return true;
            }
            $class = $classes[$class]['parent'];
        }
        return false;
    }

    /**
     * The classes a file imports, by the name the file uses for them.
     *
     * @return array<string, string>
     */
    protected function imports(string $source): array
    {
        $imports = [];
        preg_match_all('~^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;~m', $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $name = $match[2] ?? substr((string) strrchr('\\'.$match[1], '\\'), 1);
            $imports[$name] = $match[1];
        }
        return $imports;
    }

    /**
     * @param array<string, string> $sources
     */
    protected function matches(string $regex, array $sources): bool
    {
        foreach ($sources as $source) {
            if (1 === preg_match($regex, $source)) {
                return true;
            }
        }
        return false;
    }

    /**
     * The full name of the class that a class declaration extends.
     *
     * @param array<string, string> $imports
     */
    protected function parentName(string $parent, string $prefix, array $imports): string
    {
        if ('' === $parent || str_starts_with($parent, '\\')) {
            return ltrim($parent, '\\');
        }
        $alias = (string) strtok($parent, '\\');
        if (isset($imports[$alias])) {
            return $imports[$alias].substr($parent, strlen($alias));
        }
        return $prefix.$parent;
    }

    /**
     * The contents of WooCommerce's files, by path.
     *
     * @param string $type php or text
     *
     * @return array<string, string>
     */
    protected function sources(string $type): array
    {
        if (isset($this->sources[$type])) {
            return $this->sources[$type];
        }
        $extensions = 'php' === $type ? ['php'] : static::TEXT_EXTENSIONS;
        $folders = 'php' === $type ? static::PHP_FOLDERS : static::TEXT_FOLDERS;
        $this->sources[$type] = [];
        foreach ($folders as $folder) {
            if (!is_dir("{$this->folder}/{$folder}")) {
                continue;
            }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$this->folder}/{$folder}", FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (in_array($file->getExtension(), $extensions, true)) {
                    $this->sources[$type][$file->getPathname()] = (string) file_get_contents($file->getPathname());
                }
            }
        }
        return $this->sources[$type];
    }

    protected function status(bool $found, bool $deprecated = false): string
    {
        if ($found) {
            return '';
        }
        if ($deprecated) {
            return 'DEPRECATED';
        }
        return 'GONE';
    }

    protected function version(): string
    {
        preg_match('~^\s*\*\s*Version:\s*(\S+)~m', (string) file_get_contents("{$this->folder}/woocommerce.php"), $version);
        return $version[1] ?? 'of an unknown version';
    }
}

exit((new WooCommerceCheck($argv))->run());
