<?php

use GeminiLabs\SiteReviews\Addons\Registry;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Licensing\Controllers\Controller;
use GeminiLabs\SiteReviews\Licensing\License;
use GeminiLabs\SiteReviews\Modules\AdminNotices;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Notices\LicenseExpiredNotice;
use GeminiLabs\SiteReviews\Notices\LicenseMissingNotice;

use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\interceptHttp;
use function GeminiLabs\SiteReviews\Tests\licenseServer;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * Licences: the premium addons' keys, and the two banners that nag about them.
 *
 * None of this exists on a free site — the first thing to get right. Everything hangs off
 * glsr()->retrieve('licensed'), the addons that declared `const LICENSED = true`. Empty on a free
 * site, so License answers `isLicensed()` with false and both banners return immediately:
 * nagging a free user about a licence they never bought would be worse than wrong.
 *
 * With licensed addons, three states, each its own outcome:
 *
 *   missing   installed, no key entered.               → the "missing" banner
 *   expired   a key entered, licence run out.          → the "expired" banner
 *   invalid   key wrong or another site's.            → an error on save
 *   disabled  key revoked in the store.                → its own error on save
 *
 * Both banners are type `banner`, and AdminNotices renders only one banner per
 * page, so an addon both missing a key and holding an expired one does not stack two.
 *
 * Everything the licence server says is a lie until proven: responses are restricted through
 * CheckLicenseDefaults before anything reads them, and the HTTP is intercepted so no test reaches
 * the real one.
 */

beforeEach(function () {
    resetPluginState();
    wp_set_current_user(createUser(['role' => 'administrator']));
    set_current_screen(glsr()->post_type);
});

afterEach(function () {
    set_current_screen('front');
});

/**
 * The premium addon these tests licence. A function rather than a const, because a const declared
 * in a Pest test file is a GLOBAL constant and would collide with the next file that wanted one.
 */
function addonId(): string
{
    return 'site-reviews-images';
}

/**
 * A premium addon that has registered itself as one that needs a licence — which is what
 * `const LICENSED = true` on its Application class does (Application::append('licensed', …)).
 */
function licensedAddon(string $license = '', ?string $addonId = null): void
{
    $addonId ??= addonId();
    glsr()->append('licensed', ['name' => $addonId], $addonId);
    glsr(OptionManager::class)->set("settings.licenses.{$addonId}", $license);
}

// licenseServer() moved to Support/helpers.php: UpdateControllerTest replays the
// captured update-server fixtures through it too.

/**
 * What a notice prints if it is relevant.
 */
function renderedLicenseNotice(string $class): string
{
    $notice = new $class();
    if (!$notice->isRelevant()) {
        return '';
    }
    ob_start();
    $notice->render();

    return (string) ob_get_clean();
}

/*
 * The free site, which is most of them.
 */

test('a site with no premium addons is never nagged about a licence', function () {
    // No licensed addons registered at all — which is the state of every free install. Neither
    // banner may render, and neither may make an HTTP request to find that out.
    $asked = licenseServer([]);

    expect(renderedLicenseNotice(LicenseMissingNotice::class))->toBe('')
        ->and(renderedLicenseNotice(LicenseExpiredNotice::class))->toBe('');
    expect($asked)->toHaveCount(0); // and the licence server was never asked
});

/*
 * The banners.
 */

test('an installed addon with no licence key is told so', function () {
    licensedAddon(''); // installed, never activated
    licenseServer([]);

    expect(renderedLicenseNotice(LicenseMissingNotice::class))
        ->toContain('glsr-notice--banner')
        ->toContain('data-notice="license-missing"');
});

test('an addon with no key is not ALSO told its licence expired', function () {
    // There is no licence to expire. The two banners read almost the same at a glance, and the
    // wrong one sends the person to renew something they never bought.
    licensedAddon('');
    licenseServer([]);

    expect(renderedLicenseNotice(LicenseExpiredNotice::class))->toBe('');
});

test('an addon whose licence has run out is told to renew it', function () {
    licensedAddon('a-licence-key');
    $asked = licenseServer(['check_license' => [
        'success' => true,
        'license' => 'expired',
        'expires' => '2020-01-01 23:59:59',
    ]]);

    expect(renderedLicenseNotice(LicenseExpiredNotice::class))
        ->toContain('glsr-notice--banner')
        ->toContain('data-notice="license-expired"');
    // The key was really read back and the server was really asked — every other test in this
    // file would be satisfied by an empty licence key, so this is the one that proves the path.
    expect($asked->getArrayCopy())->toBe(['check_license']);
});

test('an addon with a licence in good standing is not nagged at all', function () {
    // The state every paying customer is in, on every admin page load. Neither banner.
    licensedAddon('a-licence-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid']]);

    expect(renderedLicenseNotice(LicenseMissingNotice::class))->toBe('')
        ->and(renderedLicenseNotice(LicenseExpiredNotice::class))->toBe('');
});

test('only one banner is shown at a time, however many are true', function () {
    // A real two-addon site: one installed with no key at all, one whose key has expired. BOTH
    // conditions hold, so both banners would render — and two full-width banners stacked above the
    // reviews table push the table off the screen.
    //
    // The expired banner comes first in the order.
    licensedAddon('', 'site-reviews-images');            // missing
    licensedAddon('an-expired-key', 'site-reviews-woocommerce'); // expired
    licenseServer(['check_license' => [
        'success' => true,
        'license' => 'expired',
        'expires' => '2020-01-01 23:59:59',
    ]]);

    expect(renderedLicenseNotice(LicenseMissingNotice::class))->not->toBe('')
        ->and(renderedLicenseNotice(LicenseExpiredNotice::class))->not->toBe('');

    wp_set_current_user(createUser(['role' => 'administrator']));
    set_current_screen('edit-'.glsr()->post_type);
    ob_start();
    glsr(AdminNotices::class)->render();
    $notices = (string) ob_get_clean();
    set_current_screen('front');

    expect($notices)->toContain('data-notice="license-expired"')
        ->not->toContain('data-notice="license-missing"');
});

/*
 * Saving a licence key on the settings page.
 */

test('a licence the server calls valid is kept', function () {
    $asked = licenseServer(['check_license' => ['success' => true, 'license' => 'valid']]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-good-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('a-good-key');
    expect($asked->getArrayCopy())->toBe(['check_license']); // and it did not try to activate it
});

test('a licence the server does not recognise is thrown away, not saved', function () {
    licenseServer(['check_license' => ['success' => false]]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-bad-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('');
    expect(glsr(Notice::class)->get())->toContain('A license you entered is invalid.');
});

test('a licence that has been disabled is thrown away too', function () {
    // `success` is true — the server answered perfectly well. It is the ANSWER that is no.
    licenseServer(['check_license' => ['success' => true, 'license' => 'disabled']]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-disabled-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('')
        ->and(glsr(Notice::class)->get())->toContain('has been disabled')
        ->and(glsr(Notice::class)->get())->toContain('account/support/')
        ->and(glsr(Notice::class)->get())->not->toContain('is invalid');
});

test('a saved licence is kept when the licence server gives no answer', function () {
    // An outage is not a verdict. Throwing the key away would lose it for good, and the
    // person would have to find it again before updates came back.
    add_filter('site-reviews/api/args', fn ($args) => array_replace($args, ['max_retries' => 1]));
    licensedAddon('a-saved-key');
    interceptHttp(['response' => ['code' => 503, 'message' => 'Service Unavailable']]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-saved-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('a-saved-key')
        ->and(glsr(Notice::class)->get())->toContain('could not be reached')
        ->and(glsr(Notice::class)->get())->not->toContain('is invalid');
});

test('a new licence is not saved when the licence server gives no answer', function () {
    // A key is only saved once the server has said it is valid.
    add_filter('site-reviews/api/args', fn ($args) => array_replace($args, ['max_retries' => 1]));
    interceptHttp(['response' => ['code' => 503, 'message' => 'Service Unavailable']]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-new-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('')
        ->and(glsr(Notice::class)->get())->toContain('could not be reached');
});

test('a changed licence keeps the saved one when the licence server gives no answer', function () {
    // The new key is not saved, and not saving it must not delete the key that was.
    add_filter('site-reviews/api/args', fn ($args) => array_replace($args, ['max_retries' => 1]));
    licensedAddon('a-saved-key');
    interceptHttp(['response' => ['code' => 503, 'message' => 'Service Unavailable']]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-new-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('a-saved-key')
        ->and(glsr(Notice::class)->get())->toContain('could not be reached');
});

/*
 * The check that outlives an outage.
 *
 * The daily cache holds only a success. Once it expires while the licence server is down,
 * nothing would say the site is premium and the upgrade pitches would come back until the
 * server answers again. So LicenseServer keeps the last check the server gave for three days
 * and stands it in for a check nobody asked for while the server cannot be reached. A forced
 * check, Check on the License row, still says the server could not be reached.
 */

/**
 * The licence server goes down: the daily cache is emptied and every request is refused.
 */
function licenseServerDown(): void
{
    glsr(GeminiLabs\SiteReviews\Api::class, ['url' => GeminiLabs\SiteReviews\Licensing\LicenseServer::baseUrl()])->flushAll('check_license');
    add_filter('site-reviews/api/args', fn ($args) => array_replace($args, ['max_retries' => 0]));
    interceptHttp(['response' => ['code' => 503, 'message' => 'Service Unavailable']]);
    glsr(License::class)->reset(); // the next read is another request
}

/**
 * The check stored for an addon in the one row that holds them, or null.
 */
function lastCheck(string $addonId): ?array
{
    $checks = (array) get_option(glsr()->prefix.'license_checks');
    return $checks[$addonId] ?? null;
}

/**
 * Time passes: the stored check ages, and the next read is another request.
 */
function ageLastCheck(string $addonId, int $seconds): void
{
    $checks = (array) get_option(glsr()->prefix.'license_checks');
    $checks[$addonId]['time'] = time() - $seconds;
    update_option(glsr()->prefix.'license_checks', $checks, false);
    glsr(License::class)->reset();
}

test('the last check stands in for three days while the licence server cannot be reached', function () {
    licensedAddon('a-premium-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    expect(glsr(License::class)->isPremium())->toBeTrue();

    licenseServerDown();
    expect(glsr(License::class)->isPremium())->toBeTrue()
        ->and(glsr(License::class)->isInvalid())->toBeFalse()
        ->and(glsr(License::class)->premiumKey())->toBe('a-premium-key');

    ageLastCheck(addonId(), 4 * DAY_IN_SECONDS);
    expect(glsr(License::class)->isPremium())->toBeFalse()
        ->and(glsr(License::class)->isInvalid())->toBeFalse(); // nothing is known again
});

test('an expired check stands in too, so the renewal banner stays', function () {
    licensedAddon('an-expired-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'expired', 'expires' => '2020-01-01 23:59:59']]);
    expect(glsr(License::class)->isExpired())->toBeTrue();

    licenseServerDown();
    expect(glsr(License::class)->isExpired())->toBeTrue();
});

test('a key changed during the outage does not inherit the check of the old one', function () {
    licensedAddon('an-old-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    glsr(License::class)->isPremium();

    licenseServerDown();
    licensedAddon('a-new-key');
    expect(glsr(License::class)->isPremium())->toBeFalse()
        ->and(glsr(License::class)->isInvalid())->toBeFalse();
});

test('Check on the License row still says the server could not be reached', function () {
    // The row is where somebody goes to find out what is wrong. A stale "valid" there would
    // send them away thinking the server answered.
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-premium', 'a-premium-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    glsr(License::class)->isPremium();

    licenseServerDown();
    expect(glsr(GeminiLabs\SiteReviews\Licensing\LicenseRow::class)->check(true)->isReachable())->toBeFalse()
        ->and(glsr(License::class)->premiumKey())->toBe('a-premium-key'); // while the status keeps the check
});

test('the check is written once an hour, not on every admin page', function () {
    // An hour keeps the stored time close to the last real check, so the three days are three days.
    licensedAddon('a-premium-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    glsr(License::class)->isPremium();

    ageLastCheck(addonId(), 30 * MINUTE_IN_SECONDS);
    $halfAnHourAgo = lastCheck(addonId())['time'];
    glsr(License::class)->isPremium();
    expect(lastCheck(addonId())['time'])->toBe($halfAnHourAgo); // the same check, younger than an hour

    ageLastCheck(addonId(), 2 * HOUR_IN_SECONDS);
    glsr(License::class)->isPremium();
    expect(lastCheck(addonId())['time'])->toBeGreaterThan(time() - 5); // written again
});

test('the stored checks are one option row that is not autoloaded', function () {
    // 8.3.6 kept one autoloaded row per addon, which every request of the site loaded for nothing.
    global $wpdb;
    licensedAddon('a-premium-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    glsr(License::class)->isPremium();

    $autoload = $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", glsr()->prefix.'license_checks'));

    expect(lastCheck(addonId()))->toBeArray()
        ->and($autoload)->toBe('off');
});

test('deactivating or deleting the premium key deletes its stored check', function () {
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-premium', 'a-premium-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    glsr(License::class)->isPremium();
    expect(lastCheck('site-reviews-premium'))->toBeArray();

    glsr(GeminiLabs\SiteReviews\Licensing\LicenseRow::class)->flush(); // what Deactivate and Delete call

    expect(lastCheck('site-reviews-premium'))->toBeNull();
});

test('the status is built once a request, and again after a reset', function () {
    // Ten places read it on an admin page. A reset is what a flush does; a key change rebuilds it on its own.
    licensedAddon('a-premium-key');
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    expect(glsr(License::class)->isPremium())->toBeTrue();

    glsr(GeminiLabs\SiteReviews\Api::class, ['url' => GeminiLabs\SiteReviews\Licensing\LicenseServer::baseUrl()])->flushAll('check_license');
    licenseServer(['check_license' => ['success' => false, 'license' => 'invalid']]);
    expect(glsr(License::class)->isPremium())->toBeTrue(); // the same request: nothing is asked again

    glsr(License::class)->reset();
    expect(glsr(License::class)->isPremium())->toBeFalse();

    licensedAddon('another-key'); // a changed key rebuilds it without a reset
    licenseServer(['check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true]]);
    expect(glsr(License::class)->isPremium())->toBeTrue();
});

test('a licence that could not be checked is not reported as invalid', function () {
    // The status feeds the licence banners on every admin page. No answer says nothing
    // about the licence either way.
    add_filter('site-reviews/api/args', fn ($args) => array_replace($args, ['max_retries' => 1]));
    licensedAddon('a-licence-key');
    interceptHttp(['response' => ['code' => 503, 'message' => 'Service Unavailable']]);

    expect(glsr(License::class)->isInvalid())->toBeFalse();
});

test('an EXPIRED licence is kept, and the person is told to renew it', function () {
    // Deliberately not thrown away, and this is the one that would be easy to get wrong. An
    // expired licence is a real licence — it stops updates, it does not stop the addon working —
    // and deleting the key would mean the person has to dig it out of an email to renew.
    licenseServer(['check_license' => [
        'success' => true,
        'license' => 'expired',
        'expires' => '2020-01-01 23:59:59',
    ]]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'an-expired-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('an-expired-key'); // still there
    expect(glsr(Notice::class)->get())->toContain('has expired')
        ->toContain('renew');
});

test('a licence that is simply not activated here yet is activated, and kept', function () {
    // The ordinary path for somebody pasting their key in for the first time: the server says
    // "valid key, not activated on this site, and you have activations left", so the plugin
    // activates it for them rather than making them go and do it on their account page.
    $asked = licenseServer([
        'check_license' => ['success' => true, 'license' => 'inactive', 'activations_left' => 2],
        'activate_license' => ['success' => true, 'license' => 'valid'],
    ]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-new-key']],
    ]);

    expect($asked->getArrayCopy())->toBe(['check_license', 'activate_license']);
    expect($options['settings']['licenses'][addonId()])->toBe('a-new-key');
    expect(glsr(Notice::class)->get())->toContain('has been activated');
});

test('a licence with no activations left is not silently kept', function () {
    // Every seat is used on other sites. The plugin cannot fix that from here, so it says exactly
    // where to go and what to click — and does not save a key that would not work.
    licenseServer(['check_license' => [
        'success' => true,
        'license' => 'site_inactive',
        'license_limit' => 3,
        'activations_left' => 0,
    ]]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-used-up-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('');
    expect(glsr(Notice::class)->get())->toContain('Manage Sites');
});

test('an unlimited licence not yet activated here is activated like any other', function () {
    // An unlimited licence: license_limit 0 and activations_left 'unlimited', which the int cast turns into 0.
    $asked = licenseServer([
        'check_license' => [
            'success' => true,
            'license' => 'site_inactive',
            'license_limit' => 0,
            'activations_left' => 'unlimited',
        ],
        'activate_license' => ['success' => true, 'license' => 'valid'],
    ]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'an-unlimited-key']],
    ]);

    expect($asked->getArrayCopy())->toBe(['check_license', 'activate_license']);
    expect($options['settings']['licenses'][addonId()])->toBe('an-unlimited-key');
});

test('a licence for another product is thrown away, and the person is told which mistake it was', function () {
    // The server answers item_name_mismatch with success true (Requests/Check.php).
    licenseServer(['check_license' => ['success' => true, 'license' => 'item_name_mismatch']]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'another-addons-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('');
    expect(glsr(Notice::class)->get())->toContain('different product');
    expect(glsr(Notice::class)->get())->not->toContain('Manage Sites');
});

test('a saved key with no field on the form survives the save', function () {
    // The settings form posts a field for each registered addon only.
    $asked = licenseServer([]);
    $saved = ['settings' => ['licenses' => [
        'site-reviews-premium' => 'a-premium-key',
        'site-reviews-forms' => 'a-deactivated-addons-key',
        addonId() => 'an-old-key',
    ]]];

    $options = glsr(Controller::class)->sanitizeLicenses($saved, [
        'settings' => ['licenses' => [addonId() => '']], // cleared
    ]);

    expect($options['settings']['licenses'])->toBe([
        'site-reviews-premium' => 'a-premium-key',
        'site-reviews-forms' => 'a-deactivated-addons-key',
        addonId() => '',
    ]);
    expect($asked)->toHaveCount(0); // the unposted keys were not re-checked
});

test('an activation the server then refuses does not leave the key behind', function () {
    // The check said "inactive, activations left", the activation said no. Whatever the server is
    // doing, the key does not work here, so it is not saved.
    licenseServer([
        'check_license' => ['success' => true, 'license' => 'inactive', 'activations_left' => 1],
        'activate_license' => ['success' => true, 'license' => 'invalid'],
    ]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => 'a-key']],
    ]);

    expect($options['settings']['licenses'][addonId()])->toBe('');
});

test('an empty licence field is not sent to the server at all', function () {
    // Somebody clearing a key, or saving the settings page with none entered — which is every
    // save on a site with a premium addon it has not paid for yet. One HTTP request per empty
    // field, on every settings save, would be a slow settings page and a puzzled server.
    $asked = licenseServer([]);

    $options = glsr(Controller::class)->sanitizeLicenses([], [
        'settings' => ['licenses' => [addonId() => '']],
    ]);

    expect($asked)->toHaveCount(0);
    expect($options['settings']['licenses'][addonId()])->toBe('');
});

test('a premium licence marks the whole status premium', function () {
    licensedAddon('a-valid-premium-key');
    licenseServer([
        'check_license' => ['license' => 'valid', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->isLicensed())->toBeTrue()
        ->and(glsr(License::class)->isPremium())->toBeTrue()
        ->and(glsr(License::class)->isExpired())->toBeFalse();
});

test('the key the upgrade page saved counts as premium before premium is installed', function () {
    // No premium addon is registered, so the loop over licensed addons never sees this key.
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-premium', 'a-premium-key');
    $asked = licenseServer([
        'check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->isLicensed())->toBeTrue()
        ->and(glsr(License::class)->isMissing())->toBeFalse()
        ->and(glsr(License::class)->isPremium())->toBeTrue()
        ->and(glsr(License::class)->premiumKey())->toBe('a-premium-key')
        ->and($asked->getArrayCopy())->toBe(['check_license']); // the status was built once; premiumKey() read it again
});

test('a flagged key of an addon is the premium key too', function () {
    // An All Access key is flagged for every item it is checked against.
    licensedAddon('an-all-access-key');
    licenseServer([
        'check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->premiumKey())->toBe('an-all-access-key');
});

test('an expired flagged key is not offered for the install', function () {
    licensedAddon('an-expired-all-access-key');
    licenseServer([
        'check_license' => ['success' => true, 'license' => 'expired', 'expires' => '2020-01-01 23:59:59', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->isPremium())->toBeTrue() // as before: the pitch is hidden
        ->and(glsr(License::class)->isExpired())->toBeTrue()
        ->and(glsr(License::class)->premiumKey())->toBe('');
});

test('a flagged key saved under a deactivated addon is the premium key', function () {
    // Deactivating Review Forms empties the licensed list but not its key field. The key is still
    // the customer's premium key, so the install row is prefilled from it (PREMIUM-INSTALL.md).
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-forms', 'a-forms-all-access-key');
    licenseServer([
        'check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->isPremium())->toBeTrue()
        ->and(glsr(License::class)->premiumKey())->toBe('a-forms-all-access-key')
        ->and(glsr(License::class)->isLicensed())->toBeFalse() // no addon is licensed here, so no banner nags
        ->and(glsr(License::class)->isMissing())->toBeFalse();
});

test('a deactivated addon\'s key sets nothing but the premium flag', function () {
    // Its expiry or invalidity is nobody's problem on this site: the addon is gone.
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-forms', 'an-expired-all-access-key');
    licenseServer([
        'check_license' => ['success' => true, 'license' => 'expired', 'expires' => '2020-01-01 23:59:59', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->isPremium())->toBeTrue()
        ->and(glsr(License::class)->premiumKey())->toBe('') // expired: not offered for the install
        ->and(glsr(License::class)->isExpired())->toBeFalse()
        ->and(glsr(License::class)->isInvalid())->toBeFalse();
});

test('the saved keys are only looked through while no premium key is known', function () {
    // Each key looked at is a licence-server call a day, for ever. Once a valid premium key is in
    // hand, from a licensed addon or from the row, the leftover keys are not asked about.
    licensedAddon('an-all-access-key');
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-forms', 'another-key');
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-authors', 'a-third-key');
    $asked = licenseServer([
        'check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->premiumKey())->toBe('an-all-access-key')
        ->and($asked->getArrayCopy())->toBe(['check_license']); // the licensed addon's key alone
});

test('the look through the saved keys stops at the first flagged one', function () {
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-authors', 'an-authors-key');
    glsr(OptionManager::class)->set('settings.licenses.site-reviews-forms', 'a-forms-key');
    $asked = licenseServer([
        'check_license' => ['success' => true, 'license' => 'valid', 'is_premium_license' => true],
    ]);

    expect(glsr(License::class)->premiumKey())->toBe('an-authors-key')
        ->and($asked->getArrayCopy())->toBe(['check_license']);
});

test('the connect page address of the licence check is kept, and only as a URL', function () {
    $defaults = glsr(GeminiLabs\SiteReviews\Licensing\Defaults\CheckLicenseDefaults::class);

    expect($defaults->restrict(['connect_url' => 'https://niftyplugins.com/connect/'])['connect_url'])
        ->toBe('https://niftyplugins.com/connect/')
        ->and($defaults->restrict([])['connect_url'])->toBe('')
        ->and($defaults->restrict(['license' => 'item_name_mismatch'])['license'])->toBe('item_name_mismatch');
});

test('on a single site the licence URL is the home URL', function () {
    expect(glsr(GeminiLabs\SiteReviews\Licensing\LicenseServer::class)->activationUrl())->toBe(GeminiLabs\SiteReviews\Helpers\Url::home());
});

test('an installed premium plugin is premium before any licence is entered', function () {
    // The merged premium plugin hides every "Upgrade to Premium" pitch the moment it is
    // installed — a paying customer should never be sold what they already bought. The licence
    // banners still apply though: a key is what gets them updates.
    require_once glsr()->path('tests/pest/fixtures/site-reviews-premium/plugin/Application.php');
    require_once glsr()->path('tests/pest/fixtures/site-reviews-premium/plugin/Hooks.php');
    $asked = licenseServer([]);

    expect(glsr(License::class)->isPremium())->toBeFalse();

    // Registration lands on the Registry singleton's $addons property,
    // which no teardown resets — so it is backed up and restored by hand.
    $registry = new ReflectionProperty(Registry::class, 'addons');
    $registry->setAccessible(true);
    $registered = $registry->getValue(glsr(Registry::class));
    try {
        glsr()->register(GeminiLabs\SiteReviews\Premium\Shell\Application::class);
        $isPremium = glsr(License::class)->isPremium();
        $isMissing = glsr(License::class)->isMissing();
    } finally {
        $registry->setValue(glsr(Registry::class), $registered);
    }

    expect($isPremium)->toBeTrue()
        ->and($isMissing)->toBeTrue() // no key entered: the missing banner still nags
        ->and($asked)->toHaveCount(0); // and nobody asked the licence server to find that out
});
