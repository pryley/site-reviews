<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Application;
use GeminiLabs\SiteReviews\Database\Cache;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Helpers\Text;

class SystemInfo implements \Stringable
{
    public const PAD = 40;

    protected $data;

    public function __construct()
    {
        require_once \ABSPATH.'wp-admin/includes/plugin.php';
    }

    public function __toString()
    {
        return $this->get();
    }

    public function get(): string
    {
        $sections = [ // order is intentional
            'plugin' => 'Plugin',
            'addons' => 'Addons',
            'templates' => 'Template Overrides',
            'reviews' => 'Reviews',
            'action-scheduler' => 'Action Scheduler',
            'database' => 'Database',
            'server' => 'Server',
            'wordpress' => 'WordPress',
            'drop-ins' => 'Drop-ins',
            'mu-plugins' => 'Must-Use Plugins',
            'active-plugins' => 'Active Plugins',
            'inactive-plugins' => 'Inactive Plugins',
            'settings' => 'Plugin Settings',
        ];
        $results = [];
        foreach ($sections as $sectionKey => $sectionTitle) {
            $method = Helper::buildMethodName('section', $sectionKey);
            if (!method_exists($this, $method)) {
                continue;
            }
            $values = call_user_func([$this, $method]);
            $values = glsr()->filterArray("system-info/section/{$sectionKey}", $values, $this->data);
            if (empty($values)) {
                continue;
            }
            $results[] = $this->implode($sectionTitle, $values);
        }
        return implode('', $results);
    }

    public function sectionActionScheduler(): array
    {
        $counts = glsr(Queue::class)->actionCounts();
        $counts = shortcode_atts(['complete' => [], 'pending' => [], 'failed' => []], $counts);
        $result = [];
        foreach ($counts as $status => $data) {
            $data = wp_parse_args($data, ['count' => 0, 'latest' => '', 'oldest' => '']);
            $label = "Actions ({$status})";
            if (0 === $data['count']) {
                $result[$label] = $data['count'];
                continue;
            }
            if (1 === $data['count']) {
                $result[$label] = sprintf('%s (latest: %s)', $data['count'], $data['latest']);
                continue;
            }
            $result[$label] = sprintf('%s (latest: %s, oldest: %s)',
                $data['count'],
                $data['latest'],
                $data['oldest']
            );
        }
        if (0 !== $result['Actions (failed)']) {
            $result['Actions (failed)'] = $this->flag($result['Actions (failed)'], true);
        }
        $result['Data Store'] = get_class(\ActionScheduler_Store::instance());
        $result['Version'] = \ActionScheduler_Versions::instance()->latest_version();
        return $result;
    }

    public function sectionActivePlugins(): array
    {
        return $this->plugins($this->group('wp-plugins-active'));
    }

    public function sectionAddons(): array
    {
        $details = [];
        foreach (array_keys(glsr()->retrieveAs('array', 'addons')) as $addonId) {
            if ($addon = glsr($addonId)) {
                $version = $addon->version;
                if (method_exists($addon, 'storageKey')) {
                    // get the version the addon was upgraded from
                    $stored = Arr::consolidate(get_option($addon->storageKey()));
                    $version = sprintf('%s (%s)', $version, Arr::getAs('string', $stored, 'version_upgraded_from', '0.0.0') ?: '0.0.0');
                }
                $details[$addon->name] = $version;
            }
        }
        return $details;
    }

    public function sectionDatabase(): array
    {
        if (glsr(Tables::class)->isSqlite()) {
            return [
                'Database Engine' => $this->value('wp-database.db_engine'),
                'Database Version' => $this->value('wp-database.database_version'),
            ];
        }
        $engines = glsr(Tables::class)->tableEngines(true); // remove the prefix
        foreach ($engines as $engine => $tables) {
            $engines[$engine] = $this->flag(sprintf('%s (%s)', $engine, implode('|', $tables)), 'innodb' !== strtolower((string) $engine));
        }
        return [
            'Charset' => $this->value('wp-database.database_charset'),
            'Collation' => $this->value('wp-database.database_collate'),
            'Extension' => $this->value('wp-database.extension'),
            'Table Engines' => implode(', ', $engines),
            'Version (client)' => $this->value('wp-database.client_version'),
            'Version (server)' => $this->value('wp-database.server_version'),
        ];
    }

    public function sectionDropIns(): array
    {
        return $this->group('wp-dropins');
    }

    public function sectionInactivePlugins(): array
    {
        return $this->plugins($this->group('wp-plugins-inactive'));
    }

    public function sectionMuPlugins()
    {
        return $this->plugins($this->group('wp-mu-plugins'));
    }

    public function sectionPlugin(): array
    {
        $dbVersion = (string) get_option(glsr()->prefix.'db_version');
        $lastRun = glsr(Date::class)->localized(glsr(Migrate::class)->lastRun(), 'unknown');
        return [
            'Console Level' => glsr(Console::class)->humanLevel(),
            'Console Size' => glsr(Console::class)->humanSize(),
            'Database Version' => $this->flag($dbVersion ?: 'unknown', Application::DB_VERSION !== $dbVersion),
            'Last Migration Run' => $this->flag($lastRun, glsr(Migrate::class)->isMigrationNeeded()),
            'Network Activated' => Helper::ifTrue(is_plugin_active_for_network(glsr()->basename), 'Yes', 'No'),
            'Version' => sprintf('%s (%s)', glsr()->version, glsr(OptionManager::class)->get('version_upgraded_from') ?: '0.0.0'),
        ];
    }

    public function sectionReviews(): array
    {
        return array_merge($this->ratingCounts(), $this->reviewCounts());
    }

    public function sectionServer(): array
    {
        $curl = $this->value('wp-server.curl_version');
        $fileUploads = $this->value('wp-media.file_uploads');
        $permalinks = $this->value('wp-server.pretty_permalinks');
        return [
            'cURL Version' => $this->flag($curl, 'Not available' === $curl),
            'Display Errors' => $this->ini('display_errors', 'No'),
            'File Uploads' => $this->flag($fileUploads, 'Disabled' === $fileUploads),
            'GD version' => $this->value('wp-media.gd_version'),
            'Hosting Provider' => $this->hostingProvider(),
            'ImageMagick Version' => $this->value('wp-media.imagemagick_version'),
            'Intl' => $this->flag(phpversion('intl') ?: 'No', !phpversion('intl')),
            'IPv6' => var_export(defined('AF_INET6'), true),
            'Max Effective File Size' => $this->value('wp-media.max_effective_size'),
            'Max Execution Time' => $this->value('wp-server.time_limit'),
            'Max File Uploads' => $this->value('wp-media.max_file_uploads'),
            'Max Input Time' => $this->value('wp-server.max_input_time'),
            'Max Input Variables' => $this->value('wp-server.max_input_variables'),
            'Memory Limit' => $this->value('wp-server.memory_limit'),
            'Multibyte' => $this->flag(phpversion('mbstring') ?: 'No', !phpversion('mbstring')),
            'Permalinks Supported' => $this->flag($permalinks, 'No' === $permalinks),
            'PHP Version' => $this->value('wp-server.php_version'),
            'Post Max Size' => $this->value('wp-server.php_post_max_size'),
            'SAPI' => $this->value('wp-server.php_sapi'),
            'Sendmail' => $this->maskedHomePath($this->ini('sendmail_path')),
            'Server Architecture' => $this->value('wp-server.server_architecture'),
            'Server IP Address' => Helper::serverIp(),
            'Server Software' => $this->value('wp-server.httpd_software'),
            'Upload Max Filesize' => $this->value('wp-server.upload_max_filesize'),
        ];
    }

    public function sectionSettings(): array
    {
        $settings = glsr(OptionManager::class)->getArray('settings');
        $settings = Arr::flatten($settings, true);
        $settings = $this->purgeSensitiveData($settings);
        $details = [];
        foreach ($settings as $key => $value) {
            if (str_starts_with($key, 'strings') && str_ends_with($key, 'id')) {
                continue;
            }
            $details[$key] = trim(preg_replace('/\s\s+/u', '\\n', $value) ?? $value);
        }
        return $details;
    }

    /**
     * The templates in the theme with their version, the outdated ones with the latest version too.
     */
    public function sectionTemplates(): array
    {
        require_once \ABSPATH.'wp-admin/includes/file.php';
        $apps = array_map(fn ($id) => glsr($id), array_keys(glsr()->retrieveAs('array', 'addons')));
        $details = [];
        $theme = basename(get_stylesheet_directory());
        foreach (array_filter([glsr(), ...$apps]) as $app) {
            $themePath = $app->themePath();
            $files = is_dir($themePath) ? list_files($themePath) : [];
            foreach ($files ?: [] as $file) {
                $template = Str::removePrefix($file, $themePath);
                $original = $app->path("templates/{$template}");
                if (!str_ends_with($file, '.php') || 'index.php' === basename($file)) {
                    continue;
                }
                $details["{$theme}/{$app->id}/{$template}"] = is_file($original)
                    ? $this->templateStatus($file, $original)
                    : $this->flag('not used by Site Reviews', true);
            }
        }
        return $details;
    }

    public function sectionWordpress(): array
    {
        $remotePost = glsr(Cache::class)->getRemotePostTest();
        return [
            'Email Domain' => substr(strrchr((string) get_option('admin_email'), '@'), 1),
            'Environment' => $this->value('wp-core.environment_type'),
            'Hidden From Search Engines' => $this->value('wp-core.blog_public'),
            'Home URL' => $this->value('wp-core.home_url'),
            'HTTPS' => $this->value('wp-core.https_status'),
            'Language (site)' => $this->value('wp-core.site_language'),
            'Language (user)' => $this->value('wp-core.user_language'),
            'Multisite' => $this->value('wp-core.multisite'),
            'Page For Posts ID' => (string) get_option('page_for_posts'),
            'Page On Front ID' => (string) get_option('page_on_front'),
            'Permalink Structure' => $this->value('wp-core.permalink'),
            'Post Stati' => implode(', ', get_post_stati()),
            'Remote Post' => $this->flag($remotePost, 'Works' !== $remotePost),
            'SCRIPT_DEBUG' => $this->value('wp-constants.SCRIPT_DEBUG'),
            'Show On Front' => (string) get_option('show_on_front'),
            'Site URL' => $this->value('wp-core.site_url'),
            'Theme (active)' => sprintf('%s v%s by %s', $this->value('wp-active-theme.name'), $this->value('wp-active-theme.version'), $this->value('wp-active-theme.author')),
            'Theme (parent)' => $this->value('wp-parent-theme.name', 'No'),
            'Timezone' => $this->value('wp-core.timezone'),
            'User Count' => $this->value('wp-core.user_count'),
            'Version' => $this->value('wp-core.version'),
            'WP_CACHE' => $this->value('wp-constants.WP_CACHE'),
            'WP_DEBUG' => $this->value('wp-constants.WP_DEBUG'),
            'WP_DEBUG_DISPLAY' => $this->value('wp-constants.WP_DEBUG_DISPLAY'),
            'WP_DEBUG_LOG' => $this->value('wp-constants.WP_DEBUG_LOG'),
            'WP_MAX_MEMORY_LIMIT' => $this->value('wp-constants.WP_MAX_MEMORY_LIMIT'),
        ];
    }

    protected function data(): array
    {
        return $this->data ??= array_map(
            fn ($section) => array_combine(
                array_keys($fields = Arr::consolidate($section['fields'] ?? [])),
                wp_list_pluck($fields, 'value')
            ),
            glsr(Cache::class)->getSystemInfo()
        );
    }

    /**
     * The value with a ❌ before it when it's invalid, failing, unsupported or outdated.
     */
    protected function flag(string $value, bool $hasProblem): string
    {
        return $hasProblem ? "❌ {$value}" : $value;
    }

    protected function group(string $key): array
    {
        return Arr::getAs('array', $this->data(), $key);
    }

    protected function hostingProvider(): string
    {
        if (Helper::isLocalServer()) {
            return 'localhost';
        }
        $domain = parse_url($this->value('wp-core.home_url'), \PHP_URL_HOST);
        $response = glsr(Geolocation::class)->lookup($domain, true);
        $location = $response->body();
        if ($response->successful() && 'success' === ($location['status'] ?? '')) {
            $isp = $location['isp'] ?? '';
            $ip = $location['query'] ?? '';
            return "$isp ($ip)";
        }
        return 'unknown';
    }

    protected function implode(string $title, array $details): string
    {
        $strings = ['['.strtoupper($title).']'];
        $padding = max(static::PAD, ...array_map(
            fn ($key) => mb_strlen(Text::decode((string) $key), 'UTF-8'),
            array_keys($details)
        ));
        ksort($details);
        foreach ($details as $key => $value) {
            $key = Text::decode((string) $key);
            $pad = $padding - (mb_strlen($key, 'UTF-8') - strlen($key)); // str_pad() counts bytes
            $label = str_pad($key, $pad, '.');
            $strings[] = "{$label} : {$value}";
        }
        return implode(\PHP_EOL, $strings).\PHP_EOL.\PHP_EOL;
    }

    protected function ini(string $name, string $fallback = ''): string
    {
        if (function_exists('ini_get')) {
            return Helper::ifEmpty(ini_get($name), $fallback);
        }
        return 'ini_get() is disabled.';
    }

    /**
     * The value with the user's home directory masked.
     */
    protected function maskedHomePath(string $value): string
    {
        return (string) preg_replace('#(/Users/|/home/|C:\\\\Users\\\\)[^/\\\\]+#i', '~', $value);
    }

    protected function plugins(array $plugins): array
    {
        return array_map(function ($value) {
            $patterns = ['/^(Version )/', '/( \| Auto-updates (en|dis)abled)$/'];
            return preg_replace($patterns, ['v', ''], $value);
        }, $plugins);
    }

    protected function purgeSensitiveData(array $settings): array
    {
        $config = glsr()->settings();
        $config = array_filter($config, function ($field, $key) {
            return str_starts_with($key, 'settings.licenses.') || str_ends_with($key, 'api_key') || 'secret' === ($field['type'] ?? '');
        }, \ARRAY_FILTER_USE_BOTH);
        $keys = array_keys($config);
        $keys = array_map(fn ($key) => Str::removePrefix($key, 'settings.'), $keys);
        foreach ($settings as $key => &$value) {
            if (in_array($key, $keys)) {
                $value = Str::mask($value, 0, 8, 24);
            }
        }
        return $settings;
    }

    protected function ratingCounts(): array
    {
        $ratings = glsr(Query::class)->ratings();
        $results = [];
        foreach ($ratings as $type => $counts) {
            if (is_array($counts)) {
                $label = sprintf('Type: %s', $type);
                $results[$label] = array_sum($counts).' ('.implode(', ', $counts).')';
                continue;
            }
            glsr_log()->error('$ratings is not an array, possibly due to incorrectly imported reviews.')
                ->debug(compact('counts', 'ratings'));
        }
        if (empty($results)) {
            return ['Type: local' => 'No reviews'];
        }
        return $results;
    }

    protected function reviewCounts(): array
    {
        $reviews = array_filter((array) wp_count_posts(glsr()->post_type));
        $results = array_sum($reviews);
        if (0 < $results) {
            foreach ($reviews as $status => &$num) {
                $num = sprintf('%s: %d', $status, $num);
            }
            $details = implode(', ', $reviews);
            $results = "{$results} ({$details})";
        }
        return ['Reviews' => $results];
    }

    protected function templateStatus(string $file, string $original): string
    {
        $latest = $this->templateVersion($original);
        $version = $this->templateVersion($file);
        if ('' !== $version && !Helper::isVersion($version, '<', $latest)) {
            return $version;
        }
        return $this->flag(sprintf('%s (latest: %s)', $version ?: 'no version', $latest ?: 'unknown'), true);
    }

    /**
     * The @version in the header of a template.
     */
    protected function templateVersion(string $file): string
    {
        $header = (string) file_get_contents($file, false, null, 0, 8192); // only read the first 8 KB
        preg_match('/^[ \t\/*#]*@version[ \t]+([\w.+-]+)/m', $header, $matches);
        return $matches[1] ?? '';
    }

    protected function value(string $path = '', string $fallback = ''): string
    {
        return Arr::getAs('string', $this->data(), $path, $fallback);
    }
}
