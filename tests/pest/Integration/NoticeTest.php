<?php

use GeminiLabs\SiteReviews\Commands\Tools\ConfigureIpAddressProxy;
use GeminiLabs\SiteReviews\Controllers\NoticeController;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Gatekeeper;
use GeminiLabs\SiteReviews\Licensing\License;
use GeminiLabs\SiteReviews\Licensing\Status;
use GeminiLabs\SiteReviews\Modules\AdminNotices;
use GeminiLabs\SiteReviews\Notices\AbstractNotice;
use GeminiLabs\SiteReviews\Notices\GatekeeperNotice;
use GeminiLabs\SiteReviews\Notices\LicenseExpiredNotice;
use GeminiLabs\SiteReviews\Notices\LicenseMissingNotice;
use GeminiLabs\SiteReviews\Notices\LicensePremiumNotice;
use GeminiLabs\SiteReviews\Notices\LicensePromotedNotice;
use GeminiLabs\SiteReviews\Notices\MigrationNotice;
use GeminiLabs\SiteReviews\Notices\ProxyListNotice;
use GeminiLabs\SiteReviews\Notices\ProxyNotice;
use GeminiLabs\SiteReviews\Notices\UpgradedNotice;
use GeminiLabs\SiteReviews\Notices\WelcomeNotice;
use GeminiLabs\SiteReviews\Notices\WriteReviewNotice;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\TestAddon\Application as TestAddon;
use GeminiLabs\SiteReviews\Tests\AddonNotice;
use GeminiLabs\SiteReviews\Tests\InteractsWithAjax;
use GeminiLabs\SiteReviews\Tests\NullQueue;
use GeminiLabs\Vectorface\Whip\Whip;

use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\restRequest;

uses(InteractsWithAjax::class);
uses(\GeminiLabs\SiteReviews\Tests\InteractsWithExits::class);

/*
 * The admin notices.
 *
 * isEligible() checks the user's permission, the screen and if they dismissed the notice.
 * isRelevant() checks if the notice applies to the site. AdminNotices calls both before it renders
 * a notice. render() calls neither, so these tests call them first.
 *
 * Dismissal is per USER, in their meta, not an option: two admins dismiss their own, and one
 * clearing theirs does not clear the other's. It is not always forever — it can expire after an
 * interval (WriteReviewNotice, a month) or on the next version (WelcomeNotice): "not now" vs "never".
 */

beforeEach(function () {
    resetPluginState();
    wp_set_current_user(createUser(['role' => 'administrator']));
    onAReviewScreen();
});

afterEach(fn () => set_current_screen('front'));

function onAReviewScreen(): void
{
    set_current_screen('edit-'.glsr()->post_type);
}

function noticeLoaded(AbstractNotice $notice): bool
{
    return $notice->isEligible() && $notice->isRelevant();
}

/**
 * The HTML of the notices that AdminNotices renders.
 */
function adminNotices(): string
{
    ob_start();
    glsr(AdminNotices::class)->render();

    return (string) ob_get_clean();
}

function renderedNotice(AbstractNotice $notice): string
{
    if (!noticeLoaded($notice)) {
        return '';
    }
    ob_start();
    $notice->render();

    return (string) ob_get_clean();
}

/**
 * What the current user has told to go away, straight out of their meta.
 *
 * Not `(array) get_user_meta(…)`: a user with no meta gets back an empty STRING, and
 * casting that to an array gives [''] rather than []. Which is exactly why the plugin
 * itself runs it through Arr::consolidate().
 */
function dismissedNotices(): array
{
    $dismissed = get_user_meta(get_current_user_id(), AbstractNotice::USER_META_KEY, true);

    return is_array($dismissed) ? $dismissed : [];
}

/*
 * Which notice a site sees.
 */

test('a new site is welcomed, and a site that has just been updated is not', function () {
    // version_upgraded_from is '0.0.0' on a site that has never had an older version of
    // the plugin on it. The two notices are exact opposites, and showing both would be
    // welcoming somebody who has been here for years.
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');

    expect(noticeLoaded(new WelcomeNotice()))->toBeTrue();
    expect(noticeLoaded(new UpgradedNotice()))->toBeFalse();
});

test('a site that has just been updated is told so, and is not welcomed', function () {
    glsr(OptionManager::class)->set('version_upgraded_from', '7.0.0');

    expect(noticeLoaded(new UpgradedNotice()))->toBeTrue();
    expect(noticeLoaded(new WelcomeNotice()))->toBeFalse();
});

test('a notice is only shown on the plugin\'s own screens', function () {
    // admin_notices fires on every admin page there is. A plugin that draws its notice on
    // all of them is a plugin people learn to ignore.
    set_current_screen('edit-post');

    expect(noticeLoaded(new WelcomeNotice()))->toBeFalse();

    onAReviewScreen();

    expect(noticeLoaded(new WelcomeNotice()))->toBeTrue();
});

test('a notice is only shown to somebody it is meant for', function () {
    // Each notice names the capability it needs (PermissionDefaults `notices`). The
    // upgrade notice wants update_plugins, which an editor does not have — telling them
    // the plugin has been updated is telling them about something they cannot act on.
    glsr(OptionManager::class)->set('version_upgraded_from', '7.0.0');

    wp_set_current_user(createUser(['role' => 'editor']));
    expect(noticeLoaded(new UpgradedNotice()))->toBeFalse();

    wp_set_current_user(createUser(['role' => 'administrator']));
    expect(noticeLoaded(new UpgradedNotice()))->toBeTrue();
});

/*
 * Being told to go away.
 */

test('a notice that has been dismissed does not come back', function () {
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');

    (new WelcomeNotice())->dismiss();

    expect(dismissedNotices())->toHaveKey('welcome');
    expect(noticeLoaded(new WelcomeNotice()))->toBeFalse();
});

test('one person dismissing a notice does not dismiss it for everybody', function () {
    // It is user meta, not an option, and this is why: an agency administrator clicking
    // "got it" must not take the notice away from the client who has not read it.
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');
    (new WelcomeNotice())->dismiss();

    wp_set_current_user(createUser(['role' => 'administrator']));

    expect(dismissedNotices())->toBe([]);
    expect(noticeLoaded(new WelcomeNotice()))->toBeTrue();
});

test('a notice nobody is keeping track of cannot be dismissed', function () {
    // dismiss() writes nothing for a notice that is not monitored. GatekeeperNotice is
    // one: it takes itself away by deleting its transient, so recording a dismissal
    // nothing ever reads would only grow the user's meta.
    (new GatekeeperNotice())->dismiss();

    expect(dismissedNotices())->toBe([]);
});

test('a notice dismissed for a while comes back after a while', function () {
    // WriteReviewNotice's interval is a month: "not now" rather than "never". The
    // dismissal is stored with the timestamp it was made at, and read back against the
    // interval — so a stored timestamp older than the interval is a dismissal that has
    // run out.
    (new WriteReviewNotice())->dismiss(['timestamp' => current_time('timestamp'), 'version' => '']);
    expect(noticeLoaded(new WriteReviewNotice()))->toBeFalse();

    (new WriteReviewNotice())->dismiss([
        'timestamp' => current_time('timestamp') - (MONTH_IN_SECONDS + 1),
        'version' => '',
    ]);

    expect(noticeLoaded(new WriteReviewNotice()))->toBeTrue();
});

test('a notice dismissed for a version comes back for the next one', function () {
    // WelcomeNotice defers on the version rather than on a clock. Dismissed at 7.0, it is
    // back when the plugin is 8.x — which is the point: the notice is about THIS version.
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');

    (new WelcomeNotice())->dismiss(['version' => '7.0']);
    expect(noticeLoaded(new WelcomeNotice()))->toBeTrue(); // the plugin has moved on since

    (new WelcomeNotice())->dismiss(['version' => glsr()->version('minor')]);
    expect(noticeLoaded(new WelcomeNotice()))->toBeFalse(); // and this is the current one
});

test('the write-review notice waits a week before it asks for anything', function () {
    // Nobody wants to be asked for a five-star review by a plugin they installed forty
    // seconds ago. The first time it would be drawn it silently defers itself instead,
    // backdating the dismissal so that it comes back in a week rather than a month.
    expect(dismissedNotices())->toBe([]);
    $before = current_time('timestamp');

    $notice = new WriteReviewNotice();
    expect(renderedNotice($notice))->toBe(''); // not this time

    // Backdated by exactly MONTH_IN_SECONDS - WEEK_IN_SECONDS, so the month-long defer
    // interval has a week left to run. Pinned within the second or two the test itself takes.
    expect(dismissedNotices())->toHaveKey('write-review');
    $timestamp = dismissedNotices()['write-review']['timestamp'];
    expect($timestamp)->toBeGreaterThanOrEqual($before - (MONTH_IN_SECONDS - WEEK_IN_SECONDS))
        ->toBeLessThanOrEqual(current_time('timestamp') - (MONTH_IN_SECONDS - WEEK_IN_SECONDS));
});

test('the week starts on the first visit without another popup', function () {
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');

    expect(adminNotices())->toContain('data-notice="welcome"');
    expect(dismissedNotices())->not->toHaveKey('write-review');

    (new WelcomeNotice())->dismiss();

    expect(adminNotices())->not->toContain('glsr-notice--popup');
    expect(dismissedNotices())->toHaveKey('write-review');
});

test('"Not Now" brings the write-review popup back in a month, "Write a Review" in the next major version', function () {
    $aMonthAgo = current_time('timestamp') - (MONTH_IN_SECONDS + 1);
    $major = (int) glsr()->version('major');

    (new WriteReviewNotice())->dismiss(['timestamp' => $aMonthAgo, 'version' => '']);
    expect(noticeLoaded(new WriteReviewNotice()))->toBeTrue();

    (new WriteReviewNotice())->dismiss(['timestamp' => $aMonthAgo]);
    expect(noticeLoaded(new WriteReviewNotice()))->toBeFalse();

    (new WriteReviewNotice())->dismiss(['timestamp' => $aMonthAgo, 'version' => (string) ($major - 1)]);
    expect(noticeLoaded(new WriteReviewNotice()))->toBeTrue();
});

/*
 * What it looks like.
 */

test('a notice is drawn as one, and says which one it is', function () {
    // data-notice is what the dismiss button posts back, so that the right notice is the
    // one dismissed.
    glsr(OptionManager::class)->set('version_upgraded_from', '7.0.0');

    $html = renderedNotice(new UpgradedNotice());

    expect($html)->toContain('glsr-notice')
        ->toContain('data-notice="upgraded"');
});

test('the class on a notice says what kind it is, and whether it can be dismissed', function () {
    // WordPress draws the × from the `is-dismissible` class. Putting it on a notice that
    // records no dismissal would be giving somebody a button that does nothing but hide
    // the notice until the page reloads.
    $classAttr = fn (AbstractNotice $notice) => protectedMethod(get_class($notice), 'classAttr')
        ->invoke($notice);

    expect($classAttr(new WelcomeNotice()))       // a popup, and not dismissible
        ->toContain('glsr-notice--popup')
        ->not->toContain('is-dismissible');

    set_transient(glsr()->prefix.'gatekeeper', gatekeeperError(Gatekeeper::ERROR_NOT_ACTIVATED, 'Plugin A', 'a/a.php', 'a'));
    expect($classAttr(new GatekeeperNotice()))    // an ordinary error notice, dismissible
        ->toContain('notice notice-error')
        ->toContain('is-dismissible');
});

test('only one popup is drawn at a time', function () {
    // Two popups on one screen are two modal dialogs on top of each other. The one with
    // the lowest priority number is rendered.
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');
    (new WriteReviewNotice())->dismiss([
        'timestamp' => current_time('timestamp') - (MONTH_IN_SECONDS + 1),
        'version' => '',
    ]);
    expect(noticeLoaded(new WelcomeNotice()))->toBeTrue() // priority 0
        ->and(noticeLoaded(new WriteReviewNotice()))->toBeTrue(); // priority 50

    expect(adminNotices())->toContain('data-notice="welcome"')
        ->not->toContain('data-notice="write-review"');
});

/*
 * The controller behind them.
 */

test('every notice the plugin ships is given the chance to show', function () {
    // The notices are found by reading the directory, so a new one is picked up by
    // existing. Nothing registers them by name, and nothing has to be remembered.
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');

    ob_start();
    do_action('admin_notices');
    $notices = (string) ob_get_clean();

    expect($notices)->toContain('data-notice="welcome"')
        ->toContain('data-notice="license-promoted"') // a banner and a popup can show together
        ->not->toContain('data-notice="upgraded"'); // the site is a new install
});

test('asking a notice anything changes nothing', function () {
    set_transient(glsr()->prefix.'gatekeeper', gatekeeperError(Gatekeeper::ERROR_NOT_ACTIVATED, 'Plugin A', 'a/a.php', 'a'));
    $migrations = (array) get_option(glsr()->prefix.'migrations');
    $migrations[array_key_last($migrations)] = false; // a migration is needed
    update_option(glsr()->prefix.'migrations', $migrations);
    delete_option(glsr()->prefix.'last_migration_run'); // and can be queued
    glsr(OptionManager::class)->set('version_upgraded_from', '8.0.0');
    $classes = (fn () => $this->noticeClasses())->call(glsr(AdminNotices::class));
    $answers = fn () => array_map(function ($class) {
        $notice = new $class();

        return [$notice->key(), $notice->priority(), $notice->type(), $notice->isEligible(), $notice->isRelevant()];
    }, $classes);

    $first = $answers();

    expect($answers())->toBe($first)
        ->and(count($first))->toBeGreaterThan(10)
        ->and(noticeLoaded(new MigrationNotice()))->toBeTrue()
        ->and(dismissedNotices())->toBe([])
        ->and(get_transient(glsr()->prefix.'gatekeeper'))->not->toBeFalse()
        ->and(NullQueue::calls('once', 'queue/migration'))->toBe([]);
});

test('the write-review popup carries its icon and cannot be closed by the X', function () {
    // It is a popup, not a banner: it has an icon rather than a heading, and the corner dismiss is
    // turned off so the person answers its buttons ("remind me later" / "no thanks") rather than
    // flicking it away — which is what its own dismiss handling relies on.
    $notice = glsr(WriteReviewNotice::class);

    expect((fn () => $this->data())->call($notice))->toHaveKey('icon')
        ->and((fn () => $this->isDismissible())->call($notice))->toBeFalse();
});

test('an addon notice is dismissed through the same route', function () {
    // Premium and the addons ship notices that extend AbstractNotice; the route finds one by its
    // key among the classes the site-reviews/notices filter lists, outside the plugin's namespace too.
    glsr(OptionManager::class)->set('version_upgraded_from', '0.0.0');
    wp_set_current_user(createUser(['role' => 'administrator']));
    $filter = fn (array $notices) => array_merge($notices, [AddonNotice::class]);
    add_filter('site-reviews/notices', $filter);
    try {
        $response = restRequest('DELETE', '/site-reviews/v1/plugin/notices/addon');
    } finally {
        remove_filter('site-reviews/notices', $filter);
    }

    expect($response->get_status())->toBe(200)
        ->and(dismissedNotices())->toHaveKey('addon');
});

test('the notices on a review screen are caught before wordpress moves them', function () {
    // WordPress hoists admin notices to the top of the page with JS, and they flicker
    // where they were first printed on the way. The pair of injections wraps them in a
    // hidden div so that they do not — and only on the plugin's own screens, because
    // leaving an unclosed <div> on somebody else's would break their page.
    ob_start();
    glsr(NoticeController::class)->injectBeforeNotices();
    glsr(NoticeController::class)->injectAfterNotices();
    $ours = (string) ob_get_clean();

    expect($ours)->toBe('<div id="glsr-notice-catcher" class="glsr-notice-catcher"></div>');

    set_current_screen('edit-post');

    ob_start();
    glsr(NoticeController::class)->injectBeforeNotices();
    glsr(NoticeController::class)->injectAfterNotices();

    expect((string) ob_get_clean())->toBe('');
});

/*
 * The notice that sells.
 *
 * It is driven by the `licensed` register in the container rather than by a setting: the register
 * is filled at boot as the paid addons announce themselves. If it is EMPTY, this is a free site,
 * and the promotion banner is the one thing that shows.
 *
 * A standalone addon that the Premium plugin replaces is in another register (`replaced`): core
 * turns it away and says nothing, and the Premium plugin deactivates it.
 */

test('a free site is shown the premium banner', function () {
    // `licensed` is empty, which is what a site with no paid addons looks like — most of them.
    expect(renderedNotice(new LicensePromotedNotice()))
        ->toContain('glsr-notice--banner')
        ->toContain('data-notice="license-promoted"');
});

test('a site that has already paid is not sold to', function () {
    // The inverse, and the one that matters to the people who have given Paul money: a customer
    // with a licensed addon installed must never see an advertisement for it again.
    glsr()->append('licensed', ['name' => 'Site Reviews: Images'], 'site-reviews-images');

    expect(renderedNotice(new LicensePromotedNotice()))->toBe('');
});

test('the premium page does not advertise premium', function () {
    // the screen base of the premium page ends in -premium
    set_current_screen('site-review_page_glsr-premium');

    expect(noticeLoaded(new LicensePromotedNotice()))->toBeFalse();
});

test('dismissing the premium banner buys three weeks of quiet, not silence forever', function () {
    // deferInterval() is three weeks, so this is a "not now" rather than a "never" — the notice is
    // monitored, the dismissal is stored against the USER, and it lapses. A promotion that could
    // be dismissed permanently would be a promotion nobody ever saw twice; one that could not be
    // dismissed at all would be an advertisement, and this is a plugin, not a billboard.
    $notice = new LicensePromotedNotice();
    expect(noticeLoaded($notice))->toBeTrue();

    $notice->dismiss();

    expect(dismissedNotices())->toHaveKey('license-promoted');
    expect(noticeLoaded(new LicensePromotedNotice()))->toBeFalse(); // and it stays down…

    // …until the interval has passed. Backdating the dismissal is the only way to say "three
    // weeks from now" without waiting three weeks.
    $dismissed = dismissedNotices();
    $dismissed['license-promoted']['timestamp'] = current_time('timestamp') - (4 * WEEK_IN_SECONDS);
    update_user_meta(get_current_user_id(), AbstractNotice::USER_META_KEY, $dismissed);

    expect(noticeLoaded(new LicensePromotedNotice()))->toBeTrue();
});

/*
 * The Gatekeeper notice: the integrations that could not be switched on, and what to do about each.
 * It reads the errors the Gatekeeper left in a transient and, for every plugin, offers the action
 * that would fix it — activate, install or update — to whoever has the capability for it.
 */

function gatekeeperError(string $error, string $name, string $plugin, string $textdomain): array
{
    return [$plugin => [
        'error' => $error,
        'name' => $name,
        'plugin_uri' => "https://wordpress.org/plugins/{$textdomain}/",
        'textdomain' => $textdomain,
    ]];
}

test('the gatekeeper notice offers to activate, install and update the plugins an integration needs', function () {
    set_current_screen('plugins');
    wp_set_current_user(createUser(['role' => 'administrator'])); // has activate/install/update_plugins
    set_transient(glsr()->prefix.'gatekeeper', array_merge(
        gatekeeperError(Gatekeeper::ERROR_NOT_ACTIVATED, 'Plugin A', 'a/a.php', 'a'),
        gatekeeperError(Gatekeeper::ERROR_NOT_INSTALLED, 'Plugin B', 'b/b.php', 'b'),
        gatekeeperError(Gatekeeper::ERROR_NOT_SUPPORTED, 'Plugin C', 'c/c.php', 'c'),
    ));

    $notice = new GatekeeperNotice();
    $data = (fn () => $this->data())->call($notice);

    expect($data['message'])->toContain('requires the latest version')
        ->and($data['message'])->toContain('Plugin A');
    expect($data['actions'])->toContain('Activate')
        ->and($data['actions'])->toContain('Install')
        ->and($data['actions'])->toContain('Update');
});

test('the gatekeeper notice only warns when an integration is merely untested', function () {
    set_current_screen('plugins');
    wp_set_current_user(createUser(['role' => 'administrator']));
    set_transient(glsr()->prefix.'gatekeeper',
        gatekeeperError(Gatekeeper::ERROR_NOT_TESTED, 'Plugin D', 'd/d.php', 'd')
    );

    $notice = new GatekeeperNotice();
    $data = (fn () => $this->data())->call($notice);

    // the factual "has not been tested with" wording, and no button — there is
    // no action for "untested", because nothing is stopped by it
    expect($data['message'])->toContain('has not been tested with')
        ->and($data['message'])->toContain('Plugin D')
        ->and($data['actions'])->toBe('');
});

/*
 * The licence banners, which turn on and off with the licence server's answer. That answer is faked
 * here so the tests never leave the machine: the notices only ever ask License its questions.
 */

function withLicenseStatus(array $status, callable $callback): void
{
    $original = glsr(License::class);
    $fake = new class() extends License {
        public Status $fakeStatus;

        protected function status(): Status
        {
            return $this->fakeStatus;
        }
    };
    $fake->fakeStatus = new Status();
    foreach ($status as $field => $value) {
        $fake->fakeStatus->$field = $value;
    }
    glsr()->alias(License::class, $fake);
    try {
        $callback();
    } finally {
        glsr()->alias(License::class, $original);
    }
}

test('the licence-expired banner shows once a licence has lapsed, and not before', function () {
    withLicenseStatus(['licensed' => true, 'expired' => true], function () {
        expect(renderedNotice(new LicenseExpiredNotice()))->toContain('glsr-notice');
    });
    withLicenseStatus(['licensed' => true, 'expired' => false], function () {
        expect(renderedNotice(new LicenseExpiredNotice()))->toBe(''); // licensed, nothing expired
    });
    withLicenseStatus(['licensed' => false], function () {
        expect(renderedNotice(new LicenseExpiredNotice()))->toBe(''); // unlicensed, nothing to expire
    });
});

test('the licence-missing banner shows when a key is absent, and not otherwise', function () {
    withLicenseStatus(['licensed' => true, 'missing' => true], function () {
        expect(renderedNotice(new LicenseMissingNotice()))->toContain('glsr-notice');
    });
    withLicenseStatus(['licensed' => true, 'missing' => false], function () {
        expect(renderedNotice(new LicenseMissingNotice()))->toBe(''); // licensed, nothing missing
    });
});

test('the licence-promoted banner is for the UNLICENSED, so a licensed site never sees it', function () {
    withLicenseStatus(['licensed' => true], function () {
        expect(renderedNotice(new LicensePromotedNotice()))->toBe('');
    });
});

test('each version-deferred notice defers to the right granularity', function () {
    // deferVersion is what dismiss() records so a "not this version" dismissal knows when to lapse:
    // the banners come back on the next MINOR, the upgrade popup on the next MAJOR.
    expect((fn () => $this->deferVersion())->call(new LicenseExpiredNotice()))->toBe(glsr()->version('minor'))
        ->and((fn () => $this->deferVersion())->call(new LicenseMissingNotice()))->toBe(glsr()->version('minor'))
        ->and((fn () => $this->deferVersion())->call(new LicensePromotedNotice()))->toBe(glsr()->version('minor'))
        ->and((fn () => $this->deferVersion())->call(new UpgradedNotice()))->toBe(glsr()->version('major'));
});

/*
 * The migration notice.
 */

test('the migration notice stays down when nothing needs migrating', function () {
    // A freshly-migrated database with no queued migration has nothing to announce.
    onAReviewScreen();

    expect(noticeLoaded(new MigrationNotice()))->toBeFalse();
});

test('the migration notice loads while a migration is already queued', function () {
    onAReviewScreen();
    NullQueue::$isPending = true;

    try {
        expect(noticeLoaded(new MigrationNotice()))->toBeTrue();
    } finally {
        NullQueue::$isPending = false;
    }
});

/*
 * The controller's two odd jobs: the "activate it for me" link some notices carry, and
 * surviving a broken Notices directory.
 */

test('the notice activation link activates the plugin and goes back where it came from', function () {
    wp_set_current_user(createUser(['role' => 'administrator']));
    $_GET = ['action' => 'activate', 'plugin' => 'hello.php', 'trigger' => 'notice'];
    $_REQUEST['_wpnonce'] = wp_create_nonce('activate-plugin_hello.php');
    $_SERVER['HTTP_REFERER'] = admin_url('plugins.php'); // where the notice was dismissed from
    try {
        $location = $this->expectsRedirectAndExit(fn () => glsr(NoticeController::class)->activatePlugin());
    } finally {
        deactivate_plugins('hello.php', true);
        $_GET = [];
        unset($_REQUEST['_wpnonce'], $_SERVER['HTTP_REFERER']);
    }

    // the option write rolls back; what matters is the redirect went back INSTEAD of a wp_die
    expect($location)->toContain('plugins.php');
});

test('an activation link for a plugin that is not there dies with the reason', function () {
    wp_set_current_user(createUser(['role' => 'administrator']));
    $_GET = ['action' => 'activate', 'plugin' => 'nope/nope.php', 'trigger' => 'notice'];
    $_REQUEST['_wpnonce'] = wp_create_nonce('activate-plugin_nope/nope.php');
    add_filter('wp_die_handler', fn () => function ($message) {
        throw new Exception('died|'.(is_scalar($message) ? $message : ''));
    });
    $outcome = '';
    try {
        glsr(NoticeController::class)->activatePlugin();
    } catch (Exception $e) {
        $outcome = $e->getMessage();
    } finally {
        $_GET = [];
        unset($_REQUEST['_wpnonce']);
    }

    // validate_plugin() refuses a plugin file that is not on disk, and wp_die() shows its message.
    expect($outcome)->toBe('died|Plugin file does not exist.');
});

test('a link that is not the activation link is nobody\'s business', function () {
    $_GET = ['action' => 'activate', 'plugin' => 'hello.php']; // no trigger=notice
    glsr(NoticeController::class)->activatePlugin();
    $_GET = [];

    expect(is_plugin_active('hello.php'))->toBeFalse(); // untouched
});

test('a broken notices directory is logged, not a broken admin page', function () {
    add_filter('site-reviews/path',
        fn ($path, $file) => 'plugin/Notices' === $file ? '/nowhere/at/all' : $path, 10, 2);

    adminNotices();

    expect(glsr(GeminiLabs\SiteReviews\Modules\Console::class)->get())->toContain('nowhere');
});

test('the gatekeeper notice stays quiet off the admin, without caps, and for an empty error', function () {
    // off the plugin screens it does not even look
    set_current_screen('front');
    expect((new GatekeeperNotice())->isEligible())->toBeFalse();

    // a person who cannot fix a problem is not offered the buttons for it
    set_current_screen('plugins');
    wp_set_current_user(createUser(['role' => 'subscriber']));
    set_transient(glsr()->prefix.'gatekeeper', array_merge(
        gatekeeperError(Gatekeeper::ERROR_NOT_ACTIVATED, 'Plugin A', 'a/a.php', 'a'),
        gatekeeperError(Gatekeeper::ERROR_NOT_SUPPORTED, 'Plugin C', 'c/c.php', 'c'),
        ['broken/broken.php' => ['name' => 'No Error Key']], // a malformed transient entry
    ));

    $notice = new GatekeeperNotice();
    $data = (fn () => $this->data())->call($notice);

    expect(trim($data['actions']))->toBe('') // no activate, no update
        ->and($data['message'])->not->toContain('No Error Key'); // the malformed entry is skipped

    set_current_screen('front');
});

test('one banner is drawn, in an order that does not depend on the files', function () {
    withLicenseStatus(['expired' => true, 'licensed' => true, 'missing' => true, 'premiumKey' => 'a-key'], function () {
        expect(adminNotices())->toContain('data-notice="license-expired"')
            ->not->toContain('data-notice="license-missing"')
            ->not->toContain('data-notice="license-premium"');

        (new LicenseExpiredNotice())->dismiss();
        expect(adminNotices())->toContain('data-notice="license-missing"');

        (new LicenseMissingNotice())->dismiss();
        expect(adminNotices())->toContain('data-notice="license-premium"');
    });
});

test('a customer whose key includes premium is not asked to purchase it', function () {
    // no licensed plugin is active
    withLicenseStatus(['licensed' => false, 'premiumKey' => 'a-key'], function () {
        (new LicensePremiumNotice())->dismiss();

        expect(adminNotices())->not->toContain('glsr-notice--banner');
    });
});

test('a popup notice keeps off the editor, premium screens, and sites that disabled the flyout', function () {
    wp_set_current_user(createUser(['role' => 'administrator']));
    $popup = fn () => new class extends AbstractNotice {
        protected string $type = 'popup';

        public function isRelevant(): bool
        {
            return true;
        }

        public function screenAllowed(): bool
        {
            return $this->isNoticeScreen();
        }
    };

    // the screens must belong to the review post type, or the first gate answers
    // instead of the popup rules (which is what an earlier draft of this test got wrong)
    set_current_screen(glsr()->post_type); // the review EDITOR: base is 'post'
    expect($popup()->screenAllowed())->toBeFalse(); // never over the editor

    set_current_screen('edit-'.glsr()->post_type);
    $originalBase = get_current_screen()->base;
    get_current_screen()->base = 'reviews_page_site-reviews-premium';
    expect($popup()->screenAllowed())->toBeFalse(); // never over the premium pitch
    get_current_screen()->base = $originalBase; // the screen object is memoized

    expect($popup()->screenAllowed())->toBeTrue();

    add_filter('site-reviews/flyoutmenu/enabled', '__return_false');
    expect($popup()->screenAllowed())->toBeFalse(); // the popup rides the flyout menu

    set_current_screen('front');
});

test('a monitored notice with no deferral version defers to none', function () {
    wp_set_current_user(createUser(['role' => 'administrator']));
    $notice = new class extends AbstractNotice {
        public function isRelevant(): bool
        {
            return true;
        }

        protected function isMonitored(): bool
        {
            return true;
        }
    };

    $notice->dismiss();

    $dismissed = get_user_meta(get_current_user_id(), AbstractNotice::USER_META_KEY, true);
    $key = array_key_first($dismissed);
    expect($dismissed[$key]['version'])->toBe(''); // the base deferVersion
});

test('the plugin-health notices show in the network admin too', function () {
    // set_current_screen('plugins-network') really is a network-admin screen,
    // even on a single site (probed: in_admin('network') answers true).
    wp_set_current_user(createUser(['role' => 'administrator']));
    set_current_screen('plugins-network');
    try {
        $screenAllowed = fn ($notice) => (fn () => $this->isNoticeScreen())->call($notice);

        expect($screenAllowed(new GatekeeperNotice()))->toBeTrue();
    } finally {
        set_current_screen('front');
    }
});

test('and a notice is drawn in the network admin', function () {
    // admin-header.php fires network_admin_notices in the network admin, not admin_notices.
    wp_set_current_user(createUser(['role' => 'administrator']));
    set_current_screen('plugins-network');
    set_transient(glsr()->prefix.'gatekeeper',
        gatekeeperError(Gatekeeper::ERROR_NOT_ACTIVATED, 'Plugin A', 'a/a.php', 'a')
    );
    try {
        ob_start();
        do_action('network_admin_notices');
        $networkAdmin = (string) ob_get_clean();

        expect($networkAdmin)->toContain('Plugin A');
    } finally {
        set_current_screen('front');
    }
});

/*
 * The proxy header that is ignored.
 *
 * ClientIp reads a proxy header only from a trusted proxy, so a site that selected a header and
 * entered no proxies gets the address that connected to the web server. Nothing on a review says
 * so; this notice is the only place the admin finds out.
 */

function savedIpProxy(string $header, string $trustedProxies = ''): void
{
    update_option(glsr()->prefix.'ip_proxy', [
        'proxy_http_header' => $header,
        'trusted_proxies' => $trustedProxies,
    ]);
}

test('a site with a proxy header and no trusted proxies is told that the header is ignored', function () {
    savedIpProxy('x-forwarded-for');

    $notice = new ProxyNotice();

    expect(noticeLoaded($notice))->toBeTrue();
    expect(renderedNotice($notice))
        ->toContain('notice-warning')
        ->toContain('ignoring the <code>X-Forwarded-For</code> proxy HTTP header')
        ->toContain('data-expand="#tools-ip-detection"')
        ->toContain('>Configure IP Address Detection</a> tool, or set the Proxy HTTP Header to None.');
});

test('a custom proxy header is named in the notice as it was saved', function () {
    savedIpProxy('x-sucuri-clientip');

    expect(renderedNotice(new ProxyNotice()))
        ->toContain('ignoring the <code>x-sucuri-clientip</code> proxy HTTP header');
});

test('a trusted proxies list with no valid line is no trusted proxies', function () {
    // The tool drops an invalid line when it saves, but the option can be written another way.
    savedIpProxy('x-forwarded-for', '10.0.0.1/33');

    expect(noticeLoaded(new ProxyNotice()))->toBeTrue();
});

test('a site that entered its trusted proxies is not told anything', function () {
    savedIpProxy('x-forwarded-for', '10.0.0.1');

    expect(noticeLoaded(new ProxyNotice()))->toBeFalse();
});

test('a site with no proxy header is not told anything', function () {
    // Nearly every site: the option does not exist, or the header is None.
    expect(noticeLoaded(new ProxyNotice()))->toBeFalse();

    savedIpProxy('');

    expect(noticeLoaded(new ProxyNotice()))->toBeFalse();
});

test('a proxy header added by a code snippet is reported, and the notice says to remove the snippet', function () {
    // The snippet from the FAQ of 8.3 and earlier. It saves nothing in the tool, so the tool
    // shows no Trusted Proxies field until a header is selected there.
    add_action('site-reviews/whip', fn ($whip) => $whip->addCustomHeader('X-Sucuri-ClientIP'));

    $notice = new ProxyNotice();

    expect(noticeLoaded($notice))->toBeTrue();
    expect(renderedNotice($notice))
        ->toContain('ignoring the proxy HTTP header added by a code snippet')
        ->toContain('To fix it, remove the code snippet')
        ->toContain('data-expand="#tools-ip-detection"');
});

test('a code snippet that also supplies the trusted proxies is not reported', function () {
    add_action('site-reviews/whip', fn ($whip) => $whip->addCustomHeader('X-Sucuri-ClientIP'));
    add_filter('site-reviews/whip/whitelist', fn () => [
        Whip::CUSTOM_HEADERS => [
            Whip::IPV4 => ['10.0.0.1'],
            Whip::IPV6 => [],
        ],
    ]);

    expect(noticeLoaded(new ProxyNotice()))->toBeFalse();
});

test('the proxy notice cannot be dismissed, because the header stays ignored', function () {
    savedIpProxy('x-forwarded-for');

    expect(renderedNotice(new ProxyNotice()))
        ->not->toContain('is-dismissible')
        ->not->toContain('notice-dismiss');
});

test('the proxy notice is shown to somebody who can open the tool it links to', function () {
    savedIpProxy('x-forwarded-for');

    wp_set_current_user(createUser(['role' => 'author']));
    expect(noticeLoaded(new ProxyNotice()))->toBeFalse();

    wp_set_current_user(createUser(['role' => 'editor']));
    expect(noticeLoaded(new ProxyNotice()))->toBeTrue();
});

/*
 * The trusted proxies list that an earlier version saved.
 *
 * The tool of 8.3.4 and earlier dropped every plain address of a multi-line list but the last, so
 * a list from then can be shorter than the admin entered. The list had no effect then. It does
 * now, and a proxy that is missing from it has its header ignored. A list the tool saves now
 * carries the version that saved it; savedIpProxy() writes none, as the earlier tool did.
 */

test('a site with a trusted proxies list from an earlier version is asked to check it', function () {
    savedIpProxy('x-forwarded-for', '10.0.0.3');

    $notice = new ProxyListNotice();

    expect(noticeLoaded($notice))->toBeTrue();
    expect(renderedNotice($notice))
        ->toContain('notice-warning')
        ->toContain('did not save every line of the Trusted Proxies list')
        ->toContain('data-expand="#tools-ip-detection"')
        ->not->toContain('is-dismissible');
});

test('saving the tool again answers the request to check the list', function () {
    savedIpProxy('x-forwarded-for', '10.0.0.3');

    (new ConfigureIpAddressProxy(new Request([
        'proxy_http_header' => 'x-forwarded-for',
        'trusted_proxies' => "10.0.0.1\r\n10.0.0.3",
    ])))->handle();

    expect(noticeLoaded(new ProxyListNotice()))->toBeFalse();
});

test('a list that is not in use is not asked about', function () {
    // No header selected: nothing reads the list.
    savedIpProxy('', '10.0.0.3');

    expect(noticeLoaded(new ProxyListNotice()))->toBeFalse();
});

test('a list with nothing usable in it is left to the proxy notice', function () {
    savedIpProxy('x-forwarded-for');
    expect(noticeLoaded(new ProxyListNotice()))->toBeFalse();

    savedIpProxy('x-forwarded-for', '10.0.0.1/33');
    expect(noticeLoaded(new ProxyListNotice()))->toBeFalse()
        ->and(noticeLoaded(new ProxyNotice()))->toBeTrue();
});

test('the request to check the list is shown to somebody who can open the tool', function () {
    savedIpProxy('x-forwarded-for', '10.0.0.3');

    wp_set_current_user(createUser(['role' => 'author']));
    expect(noticeLoaded(new ProxyListNotice()))->toBeFalse();

    wp_set_current_user(createUser(['role' => 'editor']));
    expect(noticeLoaded(new ProxyListNotice()))->toBeTrue();
});

test('a dismissible notice brings the notices script to a screen without the admin bundle', function () {
    // The dashboard, Plugins and Updates screens load no admin bundle, so the first dismissible notice
    // enqueues the bundle's notice module built on its own, with the request config before it.
    set_current_screen('dashboard');
    wp_set_current_user(createUser(['role' => 'administrator']));
    set_transient(glsr()->prefix.'gatekeeper', gatekeeperError(Gatekeeper::ERROR_NOT_TESTED, 'Plugin D', 'd/d.php', 'd'));
    wp_dequeue_script(glsr()->id.'/admin'); // another test may have enqueued it in this process

    wp_dequeue_script(glsr()->id.'/notices');

    $notice = new GatekeeperNotice();
    $html = renderedNotice($notice);
    renderedNotice($notice); // a second notice on the page enqueues nothing more
    $inline = implode("\n", (array) wp_scripts()->get_data(glsr()->id.'/notices', 'before'));

    expect($html)->toContain('data-notice="gatekeeper"');
    expect(wp_script_is(glsr()->id.'/notices', 'enqueued'))->toBeTrue()
        ->and(wp_scripts()->registered[glsr()->id.'/notices']->src)->toContain('assets/scripts/admin/notices.js')
        ->and($inline)->toContain('window.GLSR.config = window.GLSR.config ||')
        ->and($inline)->toContain('/site-reviews/v1/')
        ->and(substr_count($inline, 'window.GLSR = window.GLSR || {};'))->toBe(1);
});
