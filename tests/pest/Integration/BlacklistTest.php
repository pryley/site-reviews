<?php

use GeminiLabs\SiteReviews\Controllers\SettingsController;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Modules\Html\SettingForm;
use GeminiLabs\SiteReviews\Modules\Validators\BlacklistValidator;
use GeminiLabs\SiteReviews\Modules\Validators\ReviewLimitsValidator;
use GeminiLabs\SiteReviews\Request;

use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The Blacklist entries and the three limit whitelists are stored as typed (the text-raw key) and read
 * as stored: a line is compared with a review's text and never printed as HTML, so a tag or a bracket in
 * it is a thing to match, as it is in WordPress's Disallowed Comment Keys.
 */

beforeEach(fn () => resetPluginState());

const BLACKLIST_TYPED = "<script>\n<a href=\"http://spam.example\">\n<a href=\n5 < 6 and x > y\nR&D\ncaf\u{E9} cr\u{E8}me";

function blacklistMatches(string $text): bool
{
    $validator = new BlacklistValidator(new Request(['content' => $text, 'email' => '', 'ip_address' => '', 'name' => '', 'title' => '']));
    return !$validator->validate()->isValid() || $validator->isBlacklisted();
}

test('the raw settings are the paths whose key is text-raw', function () {
    $raw = array_keys(array_filter(glsr()->config('settings'), fn (array $setting) => 'text-raw' === ($setting['sanitizer'] ?? '')));
    sort($raw);
    expect($raw)->toBe(OptionManager::RAW_PATHS);
});

test('an entry is stored as typed by its own tab\'s save, another tab\'s save, set(), replace() and mergeDefaults(), and the kses pass skips it', function () {
    $manager = glsr(OptionManager::class);
    $saved = fn () => glsr_get_option('forms.blacklist.entries', '', 'string');
    $manager->set('settings.forms.blacklist.entries', BLACKLIST_TYPED);
    expect($saved())->toBe(BLACKLIST_TYPED);

    $ownTab = glsr(SettingsController::class)->sanitizeSettingsCallback(['settings' => ['forms' => ['blacklist' => ['entries' => BLACKLIST_TYPED."\r\nmore"]]]]);
    update_option(glsr(OptionManager::class)->optionKey(), $ownTab);
    $manager->reload();
    expect($saved())->toBe(BLACKLIST_TYPED."\nmore"); // one kind of line break

    $otherTab = glsr(SettingsController::class)->sanitizeSettingsCallback(['settings' => ['general' => ['require_approval' => 'no']]]);
    update_option(glsr(OptionManager::class)->optionKey(), $otherTab);
    $manager->reload();
    expect($saved())->toBe(BLACKLIST_TYPED."\nmore");

    $manager->replace($manager->all());
    expect($saved())->toBe(BLACKLIST_TYPED."\nmore");

    $defaults = glsr()->defaults();
    $defaults['settings']['general']['a_new_setting'] = 'x'; // as an upgrade adds one
    glsr(\GeminiLabs\SiteReviews\Database\OptionNormalizer::class)->mergeDefaults($defaults);
    expect($saved())->toBe(BLACKLIST_TYPED."\nmore");

    $kses = protectedMethod(\GeminiLabs\SiteReviews\Database\OptionNormalizer::class, 'kses');
    expect($kses->invoke(glsr(\GeminiLabs\SiteReviews\Database\OptionNormalizer::class), ['settings' => ['forms' => ['blacklist' => ['entries' => '<script>a</script>'], 'limit_whitelist' => ['email' => '<b>x</b>']], 'general' => ['style' => '<script>a</script>']]]))
        ->toBe(['settings' => ['forms' => ['blacklist' => ['entries' => '<script>a</script>'], 'limit_whitelist' => ['email' => '<b>x</b>']], 'general' => ['style' => '']]]); // a script goes with its words
});

test('each entry matches a review that holds it as typed, case apart', function () {
    glsr(OptionManager::class)->set('settings.forms.blacklist.entries', BLACKLIST_TYPED);
    glsr(OptionManager::class)->set('settings.forms.blacklist.integration', '');

    foreach (['Look: <script>alert(1)</script>', 'Buy <a href="http://spam.example">here</a>', 'A tag <a href=x>', 'Well, 5 < 6 and x > y here', 'Our R&D team', "Lovely CAF\u{C9} CR\u{C8}ME"] as $text) {
        expect(blacklistMatches($text))->toBeTrue($text);
    }
    foreach (['Nothing to see', '5 &lt; 6 and x &gt; y', 'R&amp;D', 'a href'] as $text) {
        expect(blacklistMatches($text))->toBeFalse($text);
    }
});

test('a row that holds a list reads as a string', function () {
    glsr(OptionManager::class)->set('settings.forms.blacklist.integration', '');
    $list = fn () => ['spam', 'eggs'];
    add_filter('site-reviews/option/forms/blacklist/entries', $list);
    expect(blacklistMatches('spam and eggs'))->toBeBool();
    remove_filter('site-reviews/option/forms/blacklist/entries', $list);
});

test('the settings textarea prints an entry as text', function () {
    glsr(OptionManager::class)->set('settings.forms.blacklist.entries', BLACKLIST_TYPED);
    $form = new SettingForm(['forms' => 'Forms']);

    expect($form->build())->toContain('>'.esc_textarea(BLACKLIST_TYPED).'</textarea>')
        ->not->toContain('<script>');
});

test('a whitelisted email, IP address or username matches as typed', function () {
    $validator = new ReviewLimitsValidator(new Request([]));
    $isWhitelisted = fn (string $value, string $list) => protectedMethod(ReviewLimitsValidator::class, 'isWhitelisted')->invoke($validator, $value, $list);

    expect($isWhitelisted('a&b@x.test', "one@x.test\r\n a&b@x.test \n"))->toBeTrue()
        ->and($isWhitelisted('192.168.1.1', "10.0.0.1\n192.168.1.1"))->toBeTrue()
        ->and($isWhitelisted("ren\u{E9}", "ren\u{E9}\nbob"))->toBeTrue()
        ->and($isWhitelisted('bob', ''))->toBeFalse()
        ->and($isWhitelisted('a&amp;b@x.test', 'a&b@x.test'))->toBeFalse();
});
