<?php

use GeminiLabs\SiteReviews\Controllers\SettingsController;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Gatekeeper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Console;
use GeminiLabs\SiteReviews\Modules\Notice;

use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The settings page, on its way into the database.
 *
 * One entry point — sanitizeSettingsCallback(), which WordPress calls from register_setting() —
 * reaches everything else, and it fires for EVERY write of the option, not only form saves. So the
 * tests call it with the array the form would have posted and assert on what would be written.
 * Three kinds of work happen, easy to confuse:
 *
 *   the MERGE       the settings form is ONE form posting every tab, but the option is also written
 *                   by importers and programmatic update_option() calls that carry only part of the
 *                   tree. What a write did not carry must survive it.
 *   the RESTORING   an unticked checkbox is not posted at all, so a multi-value key is only
 *                   overwritten when its SECTION arrived on the write (the sibling fields always
 *                   post from the form) — carried-but-absent means every box was unticked and
 *                   stores []; an absent section leaves the stored list untouched.
 *   the SANITIZING  every setting runs through the sanitizer named in config/settings.php.
 *
 * One branch is out of reach: the "Settings updated." notice is behind filter_input(INPUT_POST,
 * 'option_page'), always null in a CLI process. Same limitation as the GET routes.
 */

beforeEach(function () {
    resetPluginState();
    wp_set_current_user(createUser(['role' => 'administrator']));
    glsr(Notice::class)->clear(); // a singleton: an error from an earlier test would still be in it
    glsr(Console::class)->clear();
});

/**
 * A write of the settings option: the form posts every tab; anything else
 * (importer, programmatic update) may carry any subset of the tree.
 */
function postedSettings(array $settings): array
{
    return glsr(SettingsController::class)->sanitizeSettingsCallback(['settings' => $settings]);
}

test('the settings are registered with the sanitizer as their callback', function () {
    // The whole of this file hangs off the fact that WordPress calls that method.
    global $wp_registered_settings;

    glsr(SettingsController::class)->registerSettings();

    $registered = $wp_registered_settings[glsr(OptionManager::class)->optionKey()] ?? [];
    [$object, $method] = $registered['sanitize_callback'];

    expect($registered['type'])->toBe('array')
        ->and($registered['group'])->toBe(glsr()->id)
        ->and($object)->toBeInstanceOf(SettingsController::class)
        ->and($method)->toBe('sanitizeSettingsCallback');
});

test('an option that is not the plugin settings is passed straight through', function () {
    // The callback is registered against one option, but WordPress will hand it
    // whatever is in that option — including, on a site being restored or migrated,
    // something that has no `settings` key at all. Rebuilding that into a full
    // settings array would overwrite the real ones with defaults.
    $input = ['something' => 'else'];

    expect(glsr(SettingsController::class)->sanitizeSettingsCallback($input))->toBe($input);
});

test('the settings that were not on the page are kept', function () {
    // The form posts the tab that was open, and nothing else. Every other setting has
    // to come back out of the callback exactly as it went in, or opening the Forms tab
    // and pressing Save would reset the General tab.
    $before = glsr(OptionManager::class)->get('settings.general.style');
    expect($before)->not->toBeEmpty(); // otherwise this asserts nothing

    $options = postedSettings([
        'forms' => ['required' => ['rating']],
    ]);

    expect(Arr::get($options, 'settings.general.style'))->toBe($before);
    expect(Arr::get($options, 'settings.forms.required'))->toBe(['rating']);
});

/*
 * The restoring. An unticked checkbox is not posted, so without these the last box
 * in a group could be ticked but never unticked — but only a write that carried the
 * section may empty a group, or a foreign write would wipe every stored selection.
 */

test('a checkbox group that has been emptied is saved as empty', function () {
    glsr(OptionManager::class)->set('settings.forms.required', ['rating', 'title']);

    $options = postedSettings([
        // every box unticked: the browser posts nothing for them, but the
        // section still arrives because its sibling fields always post
        'forms' => ['limit' => ''],
    ]);

    expect(Arr::get($options, 'settings.forms.required'))->toBe([])
        ->and(Arr::get($options, 'settings.forms.autofill'))->toBe([])
        ->and(Arr::get($options, 'settings.forms.limit_assignments'))->toBe([]);
});

test('the notification recipients can be emptied', function () {
    glsr(OptionManager::class)->set('settings.general.notifications', ['admin']);

    $options = postedSettings([
        'general' => ['notification_email' => ''], // nobody ticked, section carried
    ]);

    expect(Arr::get($options, 'settings.general.notifications'))->toBe([]);
});

test('a write that does not carry a section leaves its checkbox groups alone', function () {
    glsr(OptionManager::class)->set('settings.forms.required', ['rating', 'title']);
    glsr(OptionManager::class)->set('settings.general.notifications', ['admin']);

    $options = postedSettings([
        'strings' => [['s1' => 'Read more', 's2' => 'Read on']],
    ]);

    expect(Arr::get($options, 'settings.forms.required'))->toBe(['rating', 'title'])
        ->and(Arr::get($options, 'settings.general.notifications'))->toBe(['admin']);
});

test('a carried checkbox group replaces the stored list instead of index-merging into it', function () {
    // array_replace_recursive merges indexed arrays BY INDEX: ['content','email','name']
    // + ['rating'] would otherwise save as ['rating','email','name'].
    glsr(OptionManager::class)->set('settings.forms.required', ['content', 'email', 'name']);

    $options = postedSettings([
        'forms' => ['required' => ['rating']],
    ]);

    expect(Arr::get($options, 'settings.forms.required'))->toBe(['rating']);
});

test('an integration checkbox group survives a write that does not carry its section', function () {
    glsr(OptionManager::class)->set('settings.integrations.surecart.ownership', ['author']);

    $options = postedSettings([
        'forms' => ['limit' => ''],
    ]);

    expect(Arr::get($options, 'settings.integrations.surecart.ownership'))->toBe(['author']);
});

test('an integration checkbox group can be emptied', function () {
    // These never had a force-write, so before the central handling the
    // index merge made them impossible to empty at all.
    glsr(OptionManager::class)->set('settings.integrations.profilepress.account_tab_roles', ['administrator']);

    $options = postedSettings([
        'integrations' => ['profilepress' => ['enabled' => 'no']],
    ]);

    expect(Arr::get($options, 'settings.integrations.profilepress.account_tab_roles'))->toBe([]);
});

test('a custom message survives a write that does not carry the general section', function () {
    glsr(OptionManager::class)->set('settings.general.notification_message', 'my custom template');

    $options = postedSettings([
        'strings' => [['s1' => 'Read more', 's2' => 'Read on']],
    ]);

    expect(Arr::get($options, 'settings.general.notification_message'))->toBe('my custom template');
});

test('the multilingual setting survives a write that does not carry the general section', function () {
    glsr(OptionManager::class)->set('settings.general.multilingual', 'polylang');

    $options = postedSettings([
        'strings' => [['s1' => 'Read more', 's2' => 'Read on']],
    ]);

    expect(Arr::get($options, 'settings.general.multilingual'))->toBe('polylang');
});

test('an emptied notification template is restored to the default, not saved blank', function () {
    // The description on the field says so out loud: "To restore the default text,
    // save an empty template." A blank template would send a blank email.
    $default = Arr::get(glsr()->defaults(), 'settings.general.notification_message');
    expect($default)->not->toBeEmpty();

    $options = postedSettings([
        'general' => ['notification_message' => "  \n "],
    ]);

    expect(Arr::get($options, 'settings.general.notification_message'))->toBe($default);
});

test('an emptied verification message is restored to the default', function () {
    $default = Arr::get(glsr()->defaults(), 'settings.general.request_verification_message');
    expect($default)->not->toBeEmpty();

    $options = postedSettings([
        'general' => ['request_verification_message' => ''],
    ]);

    expect(Arr::get($options, 'settings.general.request_verification_message'))->toBe($default);
});

/*
 * The multilingual integrations, which refuse a fresh choice of a plugin that cannot run.
 * The fixture stands in for Polylang at the path its fake reports, POLYLANG_BASENAME.
 */

function stagePolylang(string $version): Closure
{
    $dir = WP_PLUGIN_DIR.'/'.dirname(POLYLANG_BASENAME);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    file_put_contents(WP_PLUGIN_DIR.'/'.POLYLANG_BASENAME, implode("\n", [
        '<?php',
        '/**',
        ' * Plugin Name: Polylang',
        " * Version: {$version}",
        ' */',
    ]));
    $activate = fn ($plugins) => array_merge((array) $plugins, [POLYLANG_BASENAME]);
    add_filter('option_active_plugins', $activate);
    return function () use ($activate, $dir) {
        remove_filter('option_active_plugins', $activate);
        @unlink(WP_PLUGIN_DIR.'/'.POLYLANG_BASENAME);
        @rmdir($dir);
    };
}

test('a multilingual integration whose plugin is installed is kept', function () {
    delete_transient(glsr()->prefix.'gatekeeper');
    $unstage = stagePolylang('3.9.1');
    try {
        $options = postedSettings([
            'general' => ['multilingual' => 'polylang'],
        ]);
    } finally {
        $unstage();
    }

    expect(Arr::get($options, 'settings.general.multilingual'))->toBe('polylang')
        ->and(get_transient(glsr()->prefix.'gatekeeper'))->toBeFalse();
});

test('a multilingual integration whose plugin is not installed is refused, and said so', function () {
    // Saving it would leave the setting claiming an integration that cannot run, and
    // reviews would silently stop being assigned across languages.
    delete_transient(glsr()->prefix.'gatekeeper');

    $options = postedSettings([
        'general' => ['multilingual' => 'wpml'],
    ]);

    $errors = get_transient(glsr()->prefix.'gatekeeper');
    expect(Arr::get($options, 'settings.general.multilingual'))->toBe('')
        ->and($errors['sitepress-multilingual-cms/sitepress.php']['error'])->toBe(Gatekeeper::ERROR_NOT_INSTALLED);
});

test('a multilingual integration that is installed but too old is refused', function () {
    delete_transient(glsr()->prefix.'gatekeeper');
    $unstage = stagePolylang('2.2');
    try {
        $options = postedSettings([
            'general' => ['multilingual' => 'polylang'],
        ]);
    } finally {
        $unstage();
    }

    $errors = get_transient(glsr()->prefix.'gatekeeper');
    expect(Arr::get($options, 'settings.general.multilingual'))->toBe('')
        ->and($errors[POLYLANG_BASENAME]['error'])->toBe(Gatekeeper::ERROR_NOT_SUPPORTED);
});

test('a saved multilingual integration is kept while its plugin is missing', function () {
    // A plugin switched off for a while, to debug a conflict, keeps the choice for when it is back.
    glsr(OptionManager::class)->set('settings.general.multilingual', 'wpml');

    $options = postedSettings([
        'general' => ['multilingual' => 'wpml'],
    ]);

    expect(Arr::get($options, 'settings.general.multilingual'))->toBe('wpml');
});

/*
 * The custom text.
 *
 * Every string a visitor sees can be overridden here, which makes this the one place
 * on the settings page where somebody types HTML on purpose.
 */

test('custom text keeps the tags it is allowed and loses the rest', function () {
    $options = postedSettings([
        'strings' => [
            ['s1' => 'Read more', 's2' => '<a class="x" href="/more" target="_blank">Read more</a><script>alert(1)</script>'],
        ],
    ]);

    $string = Arr::get($options, 'settings.strings.0.s2');
    expect($string)->toContain('<a class="x" href="/more" target="_blank">')
        ->not->toContain('<script'); // wp_kses, with a list of two tags
});

test('a custom string that has lost its placeholder is an error, not a saved string', function () {
    // "%s reviews" with the %s taken out prints the word "reviews" and no number, and
    // nobody would guess why. The string is still saved — it is the person's site —
    // but they are told, and told which one.
    $options = postedSettings([
        'strings' => [
            ['s1' => '%s star', 'p1' => '%s stars', 's2' => 'star', 'p2' => '%s stars'],
        ],
    ]);

    expect(glsr(Notice::class)->get())
        ->toContain('forgot to include the <code>%s</code> placeholder')
        ->toContain('star'); // the offending translation is shown as a detail
    expect(Arr::get($options, 'settings.strings.0.s2'))->toBe('star');
});

test('a plural placeholder is checked as well as a singular one', function () {
    $options = postedSettings([
        'strings' => [
            ['s1' => '%d review', 'p1' => '%d reviews', 's2' => '%d review', 'p2' => 'reviews'],
        ],
    ]);

    expect(glsr(Notice::class)->get())->toContain('<code>%d</code>');
});

test('a string with no original is dropped', function () {
    // Every entry the settings page renders has an `s1`. One without is a row the
    // browser (or something worse) has invented.
    $options = postedSettings([
        'strings' => [
            ['s2' => 'a translation of nothing'],
            ['s1' => 'Read more', 's2' => 'Read on'],
        ],
    ]);

    $strings = Arr::get($options, 'settings.strings');
    expect($strings)->toHaveCount(1);
    expect($strings[0]['s1'])->toBe('Read more');
});

/*
 * The sanitizers, which are named per setting in config/settings.php.
 */

/**
 * The hostile and ordinary values every configured key is read with.
 *
 * @return string[]
 */
function settingsCorpus(): array
{
    return [
        '<script>alert(1)</script>x',
        'Tom & Jerry <3',
        '5 < 6 and 7 > 3',
        '<a href="javascript:x" onclick="y">l</a>',
        '<!-- wp:paragraph --><p>p</p><!-- /wp:paragraph -->',
        '&star; &Abreve; &LT; &#150;',
        "line1\r\nline2",
        '<div class="wrap">[site_reviews]</div>',
        'rgb(1,2,3)',
        '42',
        'yes',
    ];
}

test('every configured key reads back as kses of its key, from a stored key output or a raw row, and is a fixed point after one write', function () {
    $normalizer = glsr(\GeminiLabs\SiteReviews\Database\OptionNormalizer::class);
    $all = glsr(OptionManager::class)->all();
    $checked = 0;
    foreach (glsr()->settings() as $path => $setting) {
        foreach (settingsCorpus() as $x) {
            $keyed = (new \GeminiLabs\SiteReviews\Modules\Sanitizer(['v' => $x], ['v' => $setting['sanitizer']]))->run()['v'];
            $expected = is_string($keyed) && !in_array($path, OptionManager::RAW_PATHS, true) ? glsr(\GeminiLabs\SiteReviews\Modules\Html\Kses::class)->filter($keyed, wp_kses_allowed_html('post')) : $keyed;
            $fromKeyed = Arr::get($normalizer->normalize(Arr::set($all, $path, $keyed)), $path);
            $fromRaw = Arr::get($normalizer->normalize(Arr::set($all, $path, $x)), $path);
            $written = Arr::get($normalizer->normalize(Arr::set($all, $path, $fromRaw)), $path); // the read, persisted by one write
            expect($fromKeyed)->toEqual($expected, "{$path} stored as the key's output: ".json_encode($x))
                ->and($fromRaw)->toEqual($expected, "{$path} stored raw: ".json_encode($x))
                ->and(Arr::get($normalizer->normalize(Arr::set($all, $path, $written)), $path))->toEqual($written, "{$path} fixed point after one write");
            ++$checked;
        }
    }
    expect($checked)->toBeGreaterThan(1000);
});

test('a sanitizer callback that reads a setting while the keys run gets the kses read, and a settings/sanitize callback\'s markup meets the key', function () {
    $reads = 0;
    $reader = function (string $class) use (&$reads) {
        ++$reads;
        glsr_get_option('general.style'); // a read inside the pass
        return $class;
    };
    $path = array_key_first(array_filter(glsr()->settings(), fn (array $setting) => 'text' === $setting['sanitizer'])); // a key the text sanitizer reads
    add_filter('site-reviews/sanitizer/text', $reader);
    try {
        expect(glsr(OptionManager::class)->set($path, 'A changed value'))->toBeTrue()
            ->and($reads)->toBeGreaterThan(0)
            ->and(glsr(OptionManager::class)->get($path))->toBe('A changed value');
    } finally {
        remove_filter('site-reviews/sanitizer/text', $reader);
    }
    $markup = fn (array $options) => Arr::set($options, 'settings.general.notification_message', '<p onclick="x">Hi <a href="https://x.test/" title="t">there</a> <script>y</script></p>');
    add_filter('site-reviews/settings/sanitize', $markup);
    try {
        $saved = postedSettings(['general' => ['notification_message' => 'typed']]);
    } finally {
        remove_filter('site-reviews/settings/sanitize', $markup);
    }
    $stored = Arr::get($saved, 'settings.general.notification_message');
    expect($stored)->toContain('<a href="https://x.test/" title="t">there</a>')
        ->not->toContain('onclick')
        ->not->toContain('<script');
});

test('the Custom Text strings of a raw row read through their rule and throw nothing', function () {
    $strings = [
        ['id' => 'a', 's1' => 'Original', 's2' => '<a class="c" href="https://x.test/" onclick="y">link</a> <b>bold</b>'],
        ['id' => 'b', 's1' => 'Plural one', 'p1' => 'Plural many', 's2' => ['an', 'array'], 'p2' => 42],
        ['id' => 'c', 's1' => ['not', 'a', 'string']],
        'not an array',
        ['id' => ['x'], 's1' => 'Kept', 's2' => 'fine'],
    ];
    $rule = glsr(\GeminiLabs\SiteReviews\Database\OptionNormalizer::class)->sanitizeStrings($strings);
    expect($rule)->toHaveCount(3)
        ->and($rule[0]['s2'])->toBe('<a class="c" href="https://x.test/">link</a> bold')
        ->and($rule[1]['s2'])->toBe('')
        ->and($rule[1]['p2'])->toBe('42')
        ->and($rule[2]['id'])->toBe('');
    update_option(glsr(OptionManager::class)->optionKey(), Arr::set(glsr(OptionManager::class)->all(), 'settings.strings', $strings));
    $translation = new \GeminiLabs\SiteReviews\Modules\Translation();
    $read = $translation->strings();
    expect(array_column($read, 's2'))->toContain('<a class="c" href="https://x.test/">link</a> bold')
        ->and(count($read))->toBe(2); // the entry with no id is dropped by the shaping, as today
});

test('the settings read costs at most 2.5 times per doubling of its text, its block openers, its Blacklist and its strings', function () {
    $normalizer = glsr(\GeminiLabs\SiteReviews\Database\OptionNormalizer::class);
    $all = glsr(OptionManager::class)->all();
    $time = function (callable $run): float {
        $best = PHP_FLOAT_MAX;
        for ($i = 0; $i < 5; ++$i) {
            $started = hrtime(true);
            $run();
            $best = min($best, (hrtime(true) - $started) / 1e6);
        }
        return $best;
    };
    $rows = [
        'every string key' => fn (int $n) => (function () use ($all, $n) {
            $row = $all;
            foreach (glsr()->settings() as $path => $setting) {
                if (is_string($setting['default'])) {
                    $row = Arr::set($row, $path, str_repeat('ab ', intdiv($n, 3)));
                }
            }
            return $row;
        })(),
        'openers at the notification message' => fn (int $n) => Arr::set($all, 'settings.general.notification_message', str_repeat("<!-- wp:paragraph -->\n", $n)),
        'Blacklist entries' => fn (int $n) => Arr::set($all, 'settings.forms.blacklist.entries', implode("\n", array_map(fn ($i) => "spam{$i}.example", range(1, $n)))),
    ];
    $sizes = ['every string key' => [512, 1024], 'openers at the notification message' => [1000, 2000], 'Blacklist entries' => [25000, 50000]];
    foreach ($rows as $name => $row) {
        $times = array_map(fn (int $n) => $time(fn () => $normalizer->normalize($row($n))), $sizes[$name]);
        expect($times[1] / max($times[0], 0.05))->toBeLessThan(2.5, "{$name}: ".implode(', ', array_map(fn ($t) => round($t, 2), $times)).' ms');
    }
    // the Custom Text rule as Translation::strings() runs it on the raw row
    $strings = [
        'strings' => fn (int $n) => array_map(fn ($i) => ['id' => "s{$i}", 's1' => "Original {$i}", 's2' => "Custom {$i}"], range(1, $n)),
    ];
    $sizes = ['strings' => [800, 1600]];
    foreach ($strings as $name => $row) {
        $times = array_map(fn (int $n) => $time(fn () => $normalizer->sanitizeStrings($row($n))), $sizes[$name]);
        expect($times[1] / max($times[0], 0.05))->toBeLessThan(2.5, "{$name}: ".implode(', ', array_map(fn ($t) => round($t, 2), $times)).' ms');
    }
});

test('every setting is put through the sanitizer its own config names', function () {
    $options = postedSettings([
        'general' => [
            'notification_email' => 'someone@example.org, not-an-email, other@example.org',
            'notifications' => ['admin', 'custom'],
        ],
    ]);

    // `emails`: each address is sanitized and the ones that are not addresses go
    expect(Arr::get($options, 'settings.general.notification_email'))
        ->toBe('someone@example.org,other@example.org');
    expect(Arr::get($options, 'settings.general.notifications'))->toBe(['admin', 'custom']);
});

test('a webhook url has to be the webhook of the service it claims to be', function () {
    // `url:discord.com`. Without the host check, the notification for every new review
    // — the reviewer's name, email and words — would be POSTed to whatever host was
    // typed into the box.
    $options = postedSettings([
        'general' => [
            'notification_discord' => 'https://discord.com/api/webhooks/123/abc',
            'notification_slack' => 'https://evil.example.com/collect',
        ],
    ]);

    expect(Arr::get($options, 'settings.general.notification_discord'))
        ->toBe('https://discord.com/api/webhooks/123/abc');
    expect(Arr::get($options, 'settings.general.notification_slack'))->toBe('');
});

test('what was saved is announced', function () {
    $announced = new ArrayObject();
    add_action('site-reviews/settings/updated', fn ($options, $input) => $announced->append($options), 10, 2);

    postedSettings(['forms' => ['required' => ['rating']]]);

    expect($announced)->toHaveCount(1);
    expect(Arr::get($announced[0], 'settings.forms.required'))->toBe(['rating']);
});

test('saving from the settings screen announces success', function () {
    // the option_page marker is what separates the settings screen submitting
    // from anything else writing the option
    $_POST['option_page'] = glsr()->id;
    try {
        postedSettings(['general' => ['require' => ['approval' => 'no']]]);

        expect(glsr(Notice::class)->get())->toContain('Settings updated');
    } finally {
        unset($_POST['option_page']);
    }
});
