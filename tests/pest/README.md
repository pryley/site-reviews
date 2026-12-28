# Site Reviews Tests

Pest 4 against a REAL WordPress — no `WP_UnitTestCase`, no polyfills. It is the
plugin's test suite and its only test runner.

## Why it does not use WordPress's test framework

Core's framework is pinned to PHPUnit 9 and Pest 4 needs PHPUnit 12, so the
suite boots WordPress itself (`bootstrap.php` requires `wp-load.php`). The two
things it needs from core's framework live in `Support/`: the post/term/user
factories and the admin-ajax harness. Isolation comes from a DB transaction per
test instead of core's rollback.

The shared tooling is `pryley/wp-plugin-tooling` (see its README): the make
targets, the isolation harness, the stub generator, the phpstan and phpcs bases,
and the phpcs, WordPressCS and wp-since installs, which `make compat` and
`make build:i18n` install on first use.

## Layout

- `Unit/` — logic against the booted WordPress: helpers, casts, sanitizers,
  encryption, the field/form HTML builders. Creates no posts, terms or users.
- `Integration/` — the database: the review manager, the query builder, the
  migrations, ajax review submissions. Gutenberg lives here too — it is
  WordPress, not a third party.
- `ThirdParty/` — the 30 integrations that need somebody else's plugin or theme
  to do anything. Kept apart because they are excluded from the coverage gate;
  see Coverage.
- `Import/` — the CSV import, and **the last suite declared in `phpunit.xml`**.
  It has to be: `ProcessCsvFile` and `ImportManager` `define('WP_IMPORTING')`, a
  constant cannot be unset, and eighteen places in the plugin read it — an
  import must not generate an avatar per review, email a verification per
  review, geolocate every IP, or flush the page cache a thousand times. All
  correct during an import, all wrong everywhere else. Declared last, there is
  nothing after it to poison. `ThirdParty/CacheTest` asserts `WP_IMPORTING` is
  NOT defined, so moving it fails loudly rather than quietly.
- `Support/` — autoloaded by composer (`autoload-dev`): `helpers.php` (the
  factories plus `resetPluginState()`), `InteractsWithAjax` (the admin-ajax
  harness), `SubmitsReviews` (the review-submission harness) and `MockClass`.
  `isolation.php` is not autoloaded: it returns the per-test `beforeEach` /
  `afterEach` closures, and each suite's `Pest.php` requires it.
- `mu-plugins/` — loads the integration stubs and disables the deprecated
  v5–v8 fallbacks. It has to be an mu-plugin: `Compat\Hooks` registers those
  fallbacks on `plugins_loaded`, which is already too late for `bootstrap.php`.
  It is inert unless `GLSR_UNIT_TESTS` is defined, so it does not affect
  ordinary web requests to the same install.

Every test — in every suite — runs inside a DB transaction that rolls
back (see `Pest.php`). The plugin's settings live in the options table, so
even a field-building test writes to the database.

**A transaction cannot isolate a test that ends it**, and two things end one: DDL
(MySQL commits implicitly on `CREATE`/`ALTER`/`DROP TABLE`) and an explicit
`START TRANSACTION`. Everything written up to that point becomes permanent and the
`ROLLBACK` finds nothing to undo. Autocommit is off, so a fresh transaction opens
straight after and the rest of the test still rolls back — the leak is always
*partial*, and surfaces elsewhere: a later run in another file dying with "Sorry,
that username already exists", because the leaked user is still there and
`user_login` is unique.

The package's `Isolation` (`Support/isolation.php`) catches this. Every test
writes a sentinel row inside its transaction and checks, after the `ROLLBACK`,
whether the row survived. If it did, the test committed, and it is failed by
name. `bootstrap.php` also purges before the first test, so a run that crashes
out cannot poison the next one.

Thirteen call sites do it legitimately and say so with `commitsTransaction()`.
A declared test ends with a `COMMIT` instead, so the cleanup it wrote after its
last DDL stays; then `purgeCommittedRows()` runs, and the test fails if it
changed the number of rows in the options, posts or terms tables. The
enumeration below is a map, not the authority —
`grep -rn "commitsTransaction();" tests/pest` is:

- all of `Import/` (one declaration, in `CsvImportTest`'s `beforeEach`) —
  `TableTmp::create()`/`drop()` are DDL, and an import cannot happen without
  them. That suite also cleans up in its own `afterEach`, with an explicit
  `COMMIT` so the rollback cannot take the cleanup with it.
- the tests that reach `Migrate::runAll()`: `ExportImportTest` ×2 (via
  `ImportSettings`), `ToolsControllerTest` ×1 (the alt=1 re-run) and
  `CliTest` ×2. `Migrate_5_25_0/MigrateReviews` wraps each of its four passes
  in `Database::beginTransaction()`/`finishTransaction()`, which on InnoDB is
  a literal `START TRANSACTION` and `COMMIT`. The migrations are idempotent in
  effect, not in isolation. (A committed `runAll()` also loses its final
  migration-record write to the rollback; `purgeCommittedRows()` repairs it.)
- the TRUNCATE and repair tools: `MaintenanceTest` ×3 and
  `PrivacyCommandsTest` ×2 and `RestReviewPartsApiTest` ×1 (`TableStats::empty()`
  TRUNCATEs, which is DDL), and `InstallTest` ×1 (drops and recreates the
  custom tables).

## Running

Requires Docker + Node. Everything runs inside wp-env: the composer
dependencies are installed in the container (PHP 8.3, see `.wp-env.json`).

    make test:install       # once: starts wp-env + composer update inside it
    make test               # all four suites
    make test:unit          # fast feedback loop
    make test:integration
    make test:thirdparty    # the integrations
    make test:import        # the CSV import (runs last: it defines WP_IMPORTING)
    make test:multisite     # the multisite suite, in its own wp-env instance (see Coverage)
    make test:woocommerce   # the WooCommerce suite, in its own wp-env instance (see Coverage)
    make test:all           # the four suites, then multisite, then WooCommerce
    make test:builders      # the real page builders, in their own wp-env instance (see The builders suite)
    make lint               # the rules of the JS standard that ESLint can check, in +/scripts (eslint.config.mjs)
    make check:all          # before a release: PHPStan, test:all, compat, lint, the browser suite, the builders suite and the WooCommerce check
    make coverage           # the PLUGIN, gated at 80% (restarts wp-env with Xdebug)

Pest needs `--test-directory=tests/pest` (it is where it looks for `Pest.php`);
the composer scripts pass it, so always go through `composer test` / `make`.

## Running against another install

Point `WP_ROOT` at any WordPress with the plugin active and a DISPOSABLE
database (the tests write to it between transaction boundaries; never point
this at a real site). `tests/pest/mu-plugins` must be reachable as an
mu-plugin — symlink it into `wp-content/mu-plugins`:

    WP_ROOT=/path/to/wordpress vendor/bin/pest --test-directory=tests/pest --testsuite=Unit

## Integrations, and the stubs

`tests/stubs` holds signature-only stubs (php-stubs style — real class and
function signatures, empty bodies) for the third-party plugins Site Reviews
integrates with. They are consumed by **both** phpstan and this suite: the test
mu-plugin requires them on `muplugins_loaded`, before the plugins load, so by
the time Site Reviews boots, `class_exists('WooCommerce')` and friends are all
true and **every integration in `plugin/Integrations` is active while the tests
run**. That is not theoretical — it is how the pre-init translation in
`Integrations\AbstractHooks::notify()` was caught: the Breakdance stub made the
integration look installed, its version check failed, and it translated on
`plugins_loaded`.

`plugin/Integrations` is therefore IN the coverage scope.

The stubs are GENERATED — `make stubs:update` regenerates them from the latest
upstream releases, driven by `tests/bin/stubs-manifest.php` (which slug comes
from where, which symbols a curated stub keeps, and why each exclusion exists).
Premium sources are local zips dropped into `tests/bin/zips/` (gitignored);
entries whose zip is absent are skipped. `make stubs` shows the manifest
and what is currently available. Two files in `tests/stubs` are NOT generated
and must never be: `akismet.php` and `wp-cli.php` are working fakes the tests
read back — the generator refuses to touch them. Polylang's working fake is
`Support/polylang-functions.php`, which the mu-plugin loads in place of the
generated `polylang.php`; that stub and `wpml.php` are for phpstan only.

### What the stubs can and cannot test

Because the bodies are empty, the stubs support exactly one half of an
integration — the half Site Reviews owns:

- **Yes:** hook registration and `isInstalled()` gating; the version gate and
  its notice; the pure transformers (`Divi`, `Elementor`, `Flatsome`,
  `WPBakery`, `Avada` — array in, array out); the SEO schema controllers
  (`RankMath`, `YoastSEO`, `SEOPress`) which filter schema arrays; the `Cache`
  integration's purge dispatch and the purge calls of the cache plugins that have a stub.
- **No:** anything that consumes a *return value* from the third party.
  `wc_get_product()` returns `null` from a stub, so `WooCommerce\ProductController::rating()`
  has nothing to read. Those paths need the real plugin installed in wp-env —
  which is what the WooCommerce suite is (see below): its own instance with a
  real WooCommerce, for the half of that one integration the stubs cannot reach.

When writing integration tests, say which of the two a test is, and do not fake
a return value into a stub to reach the second kind: a test that asserts against
a body we invented proves nothing about the real plugin.

### The integrations the stubs leave dark

A stub only wakes an integration if it satisfies that integration's
`isInstalled()` AND its version gate. The stubs track current releases
(Avada, Breakdance and WPBakery — once dark behind their version gates — pass
them since their stubs were regenerated from current premium zips; a woken
integration's filters run for real, which is why `MainControllerTest` has to
force `site-reviews/register/widgets` past Avada's refusal). Two are dark on
purpose, and the stubs are NOT to be hand-edited to change that — they are
generated (`make stubs:update`). Waking them means adding the deliberately-omitted
symbols to their `tests/bin/stubs-manifest.php` entries (each is commented
inline):

- **GamiPress** declares no `GAMIPRESS_VER`, and **WooRewards** declares neither
  `\LWS_WooRewards` nor `\LWS\WOOREWARDS\Core\Trace`.

One stub can never be loaded: **action-scheduler**, because the plugin bundles
Action Scheduler itself (`vendors/woocommerce/action-scheduler`) and the stub
would redeclare it. See `tests/pest/mu-plugins` for that list and its reasons —
it is two entries long, and both are traced.

Bricks, Divi and Flatsome are themes, not plugins: their `isInstalled()` asks
`wp_get_theme(get_template())`, which no stub can answer. They would need the
theme on disk in wp-env.

`ActiveIntegrationsTest` asserts all of the above, so it is the thing that will
tell you when a regenerated stub has changed the picture.

## Coverage

`phpunit.xml`, gated at **80%** (`composer test:coverage`). It covers everything
in `plugin/` except the third-party integrations, which its `<source>` block
excludes.

The other 30 integrations are left out of the gate on purpose: ~8,000 statements
of adapter code tested against signature-only stubs, which reach the hook
registration, the version gate and the pure transformers but stop at the first
line that reads a value back from the third party. Holding that to the gate would
punish the plugin for code it cannot exercise without the real plugins installed.
What would cover them is installing real plugins into `.wp-env.json` (the
mu-plugin already drops the stub for any plugin that is really there), not writing
more tests.

A ThirdParty test that exercises the plugin's own code still counts towards the
number, which is right — the line ran.

### The multisite suite

`tests/multisite/` is a separate, minimal suite for the branches this suite
structurally cannot reach: `is_multisite()` paths (Install, NetworkController,
per-blog constraint names) and the `EMPTY_TRASH_DAYS = 0` guard (a first-define
constant — 30 here, 0 there). It runs in its OWN wp-env instance
(`tests/multisite/.wp-env.json`, port 8892) that `make coverage:multisite` starts and
converts to a network; no transactions, no stubs — the environment is dedicated,
and every test restores what it breaks. Its clover lands in
`tests/coverage/multisite.xml`, and `make coverage:merge` folds it into the main
run's `clover.xml` as `tests/coverage/merged.xml` ("covered anywhere is
covered") and prints the merged per-file table — the view Pest cannot show
itself, since its console report only knows the run it made. `make coverage:all`
runs both suites and then the merge; both clovers must come from the same code,
or the merge invents phantom uncovered lines where the numbering skewed. The
coverage GATE stays on the main suite alone.

#### MultilingualPress on the network

The multisite suite runs the real MultilingualPress, since the integration's behaviour is what happens across two sites and a stub can reach none of it. `tests/multisite/MultilingualPressTest.php` submits a review on site 1 and reads what reached the second site: the copy, a front-end edit, a response and a delete. Without the plugin those tests skip, so a fork and a machine without the plugin still pass. Trash and restore are not covered: `EMPTY_TRASH_DAYS` is 0 in this env, so a trash is a delete on both sites.

The plugin is mapped into the env from `tests/bin/plugins/multilingualpress` (gitignored). `make multisite-env` unpacks it there from `tests/bin/zips/multilingualpress.zip` (gitignored too) and runs `tests/multisite/setup-multilingualpress.sh`: it network-activates the plugin, creates the second site, activates the Site Reviews module, gives the sites en-US and de-DE and relates them. It unpacks the zip again only when the zip has changed.

CI checks the plugin out of a private repository that holds the release as it ships, `vendor/` included, tagged by version. The repository and the tag are the `MULTILINGUALPRESS_REPOSITORY` and `MULTILINGUALPRESS_REF` values of the `multisite` job in `.github/workflows/ci.yml`. To set it up:

1. Create the private repository `pryley/multilingualpress`, commit the unzipped release (the folder that holds `multilingualpress.php`) and tag the commit `v5.0.1`.
2. Make a key pair with no passphrase: `ssh-keygen -t ed25519 -N '' -C 'site-reviews CI' -f multilingualpress-deploy-key`.
3. In the plugin repository's Settings > Deploy keys, add `multilingualpress-deploy-key.pub` with write access off.
4. In the site-reviews repository's Settings > Secrets and variables > Actions, add a secret named `MULTILINGUALPRESS_DEPLOY_KEY` holding the contents of `multilingualpress-deploy-key`.
5. Delete both key files.

To move to a new release, commit and tag it in the plugin repository, change `MULTILINGUALPRESS_REF` in the workflow and regenerate the stub from the same zip with `make stubs:update`.

### The WooCommerce suite

`tests/woocommerce/` runs the half of the WooCommerce integration the stubs
cannot reach — the paths that read a WooCommerce RETURN VALUE: rating
aggregation through a real `WC_Product`, the `wc/v3`, Store API and
wc-analytics review routes through `rest_do_request()`, the product page's
reviews tab, and `wc_customer_bought_product()` against real orders. It runs
in its OWN wp-env instance (`tests/woocommerce/.wp-env.json`, port 8894) with
WooCommerce installed from wordpress.org's `latest-stable` zip, so a new
WooCommerce release is what the suite meets next; `make test:woocommerce`
starts it and stores the setting that enables the integration (the hooks are
bound when the plugin loads, from the stored setting — too late for a test to
flip). `make coverage:woocommerce` writes `tests/coverage/woocommerce.xml`,
the third input to `make coverage:merge`.

Unlike multisite, it is the main suite in every other respect: the same
`bootstrap.php` (required, not copied), the same mu-plugin, the same per-test
transaction from `Support/isolation.php` — real WooCommerce writes, products
and orders included, roll back with everything else. Two things differ, both in
`tests/woocommerce/bootstrap.php`:

- The mu-plugin drops the WooCommerce stub because the real plugin is active
  (it keys on the plugin's main file, since wp-env names the directory after
  the zip: `woocommerce.latest-stable`).
- `GLSR_TEST_EXCLUDED_STUBS` names the stubs of the integrations whose own
  plugin is still a stub but which act on WooCommerce products (the loyalty
  and points plugins). With a real product in hand they proceed into their
  stub, which answers `null`, and die — half real and half nothing proves
  nothing about them, so they are not loaded here. The main suite still
  covers the half of each that it can.

Two things the instance decides, and no test may lean on:

- The Gatekeeper does not see WooCommerce there. wp-env names the plugin
  directory after the zip (`woocommerce.latest-stable`); the Gatekeeper keys on
  `woocommerce/woocommerce.php`, which does not exist, so it reports WooCommerce
  as not installed. CI installs it under `woocommerce/`, where the Gatekeeper
  does see it. The gatekeeper on the settings save is covered by the main
  suite's `ThirdParty/WooCommerceTest`.
- HPOS is off in this instance (`woocommerce_custom_orders_table_enabled` is
  `no`; there are no `wc_orders` tables), so orders are on the posts table.
  The factories go through `wc_create_order()` / `wc_get_order()` and do not
  care which.

`Helpers.php` beside the tests holds the suite's own factories (a product, a
completed order, the `$post`/`$product` globals a product page has); Pest
loads it itself.

### The WooCommerce check

`make check:woocommerce` searches the WooCommerce of that instance for everything `tests/bin/woocommerce-manifest.php` names: the hooks the integration listens to, the callbacks it removes, the methods it overrides, the options, templates, routes and markup. A hook is fired from a function body, which the stub generator strips, so PHPStan and the suite pass when WooCommerce removes one. Run it for each WooCommerce release, after `make env:update` has installed the release in the instance. It prints the entries that are gone or deprecated and exits 1 when there are any.

For another copy of WooCommerce, run `php tests/bin/check-woocommerce.php /path/to/woocommerce`. When the integration starts to use something new of WooCommerce, add it to the manifest: its header says what each section holds. The check doesn't see what WooCommerce adds, such as a new place that reviews are printed, so the changelog of each major release is still read by hand.

### The builders suite

`make test:builders` runs `tests/builders` against the real page builders. A stub declares a builder's classes without their bodies, so in the main suite nothing is registered, loaded or rendered by the builder. Here the builder's own classes do that. The suite runs on a developer's machine only, because most of the builders are paid products.

| Builder | Zips in `tests/bin/zips/` | Tests |
|---|---|---|
| `avada` | `avada.zip`, `fusion-builder.zip`, `fusion-core.zip` | `tests/builders/Avada` |
| `breakdance` | `breakdance.zip` | `tests/builders/Breakdance` |
| `bricks` | `bricks.zip` | `tests/builders/Bricks` |
| `divi` | `divi.zip` | `tests/builders/Divi` |
| `elementor` | none, wp-env downloads it from wordpress.org | `tests/builders/Elementor` |
| `elementor-pro` | `elementor-pro.zip`, wp-env downloads Elementor and WooCommerce from wordpress.org | `tests/builders/Elementor`, `tests/builders/ElementorPro` |
| `flatsome` | `flatsome.zip` | `tests/builders/Flatsome` |
| `wpbakery` | `js_composer.zip` | `tests/builders/WPBakery` |

- **The zips.** Each zip is the product as it is downloaded. `make test:builders` unpacks them into `tests/bin/plugins/` and unpacks a zip again only when it has changed. Both folders are gitignored.
- **The instance.** `tests/builders/.wp-env.json` (port 8898) maps each unpacked product into the themes or plugins folder. No builder is activated. WooCommerce is activated once when the instance starts, which creates its tables, and only the `elementor-pro` run loads it.
- **One run per builder.** Pest runs once per builder, with its name in the `BUILDER` environment variable. `tests/builders/bootstrap.php` reads it and names the builder's theme and plugins, and the mu-plugin answers the theme and active plugins options with them for that process. No stub is loaded, because a builder takes the stub of another plugin for the plugin.
- **A missing zip.** A builder is skipped when one of its zips is missing, and the output names the zip. `make test:builders BUILDER=bricks` runs one builder.

To add a builder: put its zip in `tests/bin/zips/`, map the unpacked folder in `tests/builders/.wp-env.json`, add its name to `BUILDERS` in the Makefile (and `BUILDER_ZIPS_{name}` when its zips aren't one of the same name), add its entry to `tests/builders/bootstrap.php` and its test suite to `tests/builders/phpunit.xml`. A free builder needs no zip: map its wordpress.org download instead, as `elementor` does.

## Conventions

- Assertions are `expect()`, with the actual value as the subject.
- The few assertions that carry a custom failure message stay as
  `$this->assertTrue(…, 'message')` — `expect()` cannot carry one.
- Helpers shared by one file are plain functions in that file; Pest test files
  share a single global function namespace, so those names are unique across
  the suite (`buildField`, `buildReviewField`, `buildSettingField`).
- Anything shared by more than one file belongs in `Support/`.
