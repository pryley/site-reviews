<?php

use GeminiLabs\SiteReviews\Modules\Html\Field;
use GeminiLabs\SiteReviews\Modules\Html\SettingField;
use GeminiLabs\SiteReviews\Modules\Html\SettingForm;
use GeminiLabs\SiteReviews\Modules\Html\Template;
use GeminiLabs\SiteReviews\Premium\Host\Application as SettingHostAddon;
use GeminiLabs\SiteReviews\Premium\HostedThing\Application as SettingHostedAddon;
use GeminiLabs\SiteReviews\TestAddon\Application as TestAddon;

use function GeminiLabs\SiteReviews\Tests\protectedMethod;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;
use function GeminiLabs\SiteReviews\Tests\unregisterAddons;

require_once glsr()->path('tests/pest/fixtures/site-reviews-premium-host/plugin/Application.php');
require_once glsr()->path('tests/pest/fixtures/site-reviews-premium-host/plugin/Hooks.php');
require_once glsr()->path('tests/pest/fixtures/site-reviews-hosted-addon/plugin/Application.php');
require_once glsr()->path('tests/pest/fixtures/site-reviews-hosted-addon/plugin/Hooks.php');

/*
 * The settings page form. The field-by-field rendering is pinned in
 * SettingFieldTest; this is the FORM's own logic — the addon tab grouping,
 * which only exists once an addon has registered settings.
 */

beforeEach(fn () => resetPluginState());

/**
 * Registers settings under a group the free plugin ships none of. The settings
 * config is memoized on the Application singleton before any test runs, so the
 * 'settings' filter can no longer reach it; the injection edits the memo and
 * hands back a restorer.
 */
function withInjectedSettings(array $fields): Closure
{
    $property = new ReflectionProperty(glsr(), 'settings');
    $property->setAccessible(true);
    $original = $property->getValue(glsr());
    $settings = $original;
    foreach ($fields as $key => $field) {
        $settings[$key] = wp_parse_args($field, ['default' => '', 'sanitizer' => 'text']);
    }
    $property->setValue(glsr(), $settings);

    return fn () => $property->setValue(glsr(), $original);
}

test('addon settings are grouped into one sub-tab per addon, alphabetically', function () {
    $restore = withInjectedSettings([
        'settings.addons.zeta.enabled' => ['label' => 'Enabled', 'type' => 'text'],
        'settings.addons.alpha.enabled' => ['label' => 'Enabled', 'type' => 'text'],
    ]);
    try {
        $form = new SettingForm(['addons' => 'Addons']);
        $data = protectedMethod(SettingForm::class, 'templateDataForAddons')->invoke($form, 'addons');

        expect(array_keys($data['settings']))->toBe(['alpha', 'zeta'])
            ->and($data['subsubsub'])->toBe(['alpha' => 'Alpha', 'zeta' => 'Zeta'])
            ->and($data['settings']['alpha'])->toContain('settings.addons.alpha.enabled');
    } finally {
        $restore();
    }
});

test('an addon sub-tab is named by its addon\'s label and sorted by it', function () {
    // The fixture's slug is test-addon and its label Gadgets: sorted by slug the
    // sub-tabs would read Beta, Mu, Gadgets; a slug no registered addon owns
    // keeps its capitalised slug.
    glsr()->register(TestAddon::class);
    $restore = withInjectedSettings([
        'settings.addons.beta.enabled' => ['label' => 'Enabled', 'type' => 'text'],
        'settings.addons.mu.enabled' => ['label' => 'Enabled', 'type' => 'text'],
        'settings.addons.test-addon.enabled' => ['label' => 'Enabled', 'type' => 'text'],
    ]);
    try {
        $form = new SettingForm(['addons' => 'Addons']);
        $data = protectedMethod(SettingForm::class, 'templateDataForAddons')->invoke($form, 'addons');

        expect(array_keys($data['settings']))->toBe(['beta', 'test-addon', 'mu'])
            ->and($data['subsubsub'])->toBe(['beta' => 'Beta', 'test-addon' => 'Gadgets', 'mu' => 'Mu']);
    } finally {
        $restore();
        unregisterAddons(TestAddon::ID);
    }
});

test('premium settings are grouped into sub-tabs as addon settings are', function () {
    $restore = withInjectedSettings([
        'settings.premium.gamma.enabled' => ['label' => 'Enabled', 'type' => 'text'],
        'settings.premium.delta.enabled' => ['label' => 'Enabled', 'type' => 'text'],
    ]);
    try {
        $form = new SettingForm(['premium' => 'Premium']);
        $data = protectedMethod(SettingForm::class, 'templateDataForPremium')->invoke($form, 'premium');

        expect(array_keys($data['settings']))->toBe(['delta', 'gamma'])
            ->and($data['tab'])->toBe('premium');
    } finally {
        $restore();
    }
});

test('the premium settings tab links its sub-tabs under the premium tab', function () {
    $html = glsr(Template::class)->build('pages/settings/premium', [
        'settings' => ['emails' => '', 'images' => ''],
        'subsubsub' => ['emails' => 'Emails', 'images' => 'Images'],
        'tab' => 'premium',
    ]);

    expect($html)->toContain('tab=premium&#038;sub=emails')
        ->and($html)->toContain('tab=premium&#038;sub=images')
        ->and($html)->toContain('id="images"');
});

test('integration settings are grouped the same way', function () {
    $restore = withInjectedSettings([
        'settings.integrations.myintegration.enabled' => ['label' => 'Enabled', 'type' => 'text'],
    ]);
    try {
        $form = new SettingForm(['integrations' => 'Integrations']);
        $data = protectedMethod(SettingForm::class, 'templateDataForIntegrations')->invoke($form, 'integrations');

        // the woken integrations (WooCommerce et al) append their own names on
        // the integration/subsubsub filter, so the assertion is containment
        expect($data['subsubsub'])->toContain('Myintegration')
            ->and($data['settings']['myintegration'])->toContain('settings.integrations.myintegration.enabled');
    } finally {
        $restore();
    }
});

test('a raw field keeps its own id instead of the hashed one', function () {
    // Setting ids are hashed because the path-based id is unwieldy; a raw field
    // is built verbatim and its id must survive as given.
    $form = new SettingForm([]);
    $field = new SettingField(['name' => 'x', 'type' => 'hidden', 'id' => 'my-verbatim-id', 'is_raw' => true]);

    protectedMethod(SettingForm::class, 'normalizeFieldId')->invoke($form, $field);

    expect($field->id)->toBe('my-verbatim-id');
});

test('a host addon\'s settings display on the tab named by its slug', function () {
    glsr()->register(SettingHostAddon::class);
    glsr()->register(SettingHostedAddon::class, glsr(SettingHostAddon::class));
    try {
        $form = new SettingForm([]);
        $field = $form->field('settings.premium-host.hosted-thing.color', ['type' => 'text']);

        expect($field->group)->toBe('premium-host');
    } finally {
        unregisterAddons(SettingHostAddon::ID, SettingHostedAddon::ID);
    }
});

/*
 * The two guards that let a foreign field through the setting form.
 *
 * Every field the form builds itself is a SettingField — field() constructs
 * fieldClass(). A field that did not come from field() can be anything: the
 * fields/all filter hands the form an arbitrary FieldContract, and an addon
 * form may set its own fieldClass(). Neither has depends_on, so both passes
 * step over anything that is not a SettingField rather than reading a
 * property it has no reason to own.
 */

test('a field the fields/all filter adds is skipped by the dependency pass', function () {
    $custom = new Field(['name' => 'custom_setting', 'type' => 'text']);
    $filter = fn (array $fields) => [...$fields, $custom];
    add_filter('site-reviews/setting-form/fields/all', $filter);
    try {
        $form = new SettingForm([]);

        expect($form['custom_setting'])->toBe($custom)
            ->and($custom->data_depends)->toBeEmpty(); // the pass never wrote one
    } finally {
        remove_filter('site-reviews/setting-form/fields/all', $filter);
    }
});

test('a textarea setting that holds characters shows a stored row decoded once, and a raw one as stored', function () {
    glsr(GeminiLabs\SiteReviews\Database\OptionManager::class)->set('settings.forms.blacklist.entries', "spam.example\n<b>bold</b> &amp; Tom");
    $form = new SettingForm(['forms' => 'Forms']);

    expect($form->build())->toContain('>'.esc_textarea("spam.example\n<b>bold</b> &amp; Tom").'</textarea>'); // text-raw: as stored, encoded once for the page

    $decoded = fn (string $name, string $value) => protectedMethod(SettingForm::class, 'textareaValue')->invoke($form, $form->field($name, ['type' => 'textarea']), $value);
    expect($decoded('settings.general.style', 'Tom &amp; Jerry &lt;3'))->toBe('Tom & Jerry <3') // a text setting: decoded once
        ->and($decoded('settings.forms.blacklist.entries', 'Tom &amp; Jerry &lt;3'))->toBe('Tom &amp; Jerry &lt;3');
});

test('a text setting prints its key\'s ceiling as its maxlength, unless the field has a smaller one', function () {
    $form = new SettingForm(['general' => 'General']);
    $setting = fn (string $sanitizer, string $type) => array_key_first(array_filter(glsr()->settings(), fn ($field) => $sanitizer === $field['sanitizer'] && $type === ($field['type'] ?? '')));
    $text = $setting('text', 'text');
    $html = $setting('text-html:a', 'textarea');
    $raw = $setting('text-raw', 'textarea');

    expect($form->field($text, ['type' => 'text'])->maxlength)->toBe(1000)
        ->and($form->field($html, ['type' => 'textarea'])->maxlength)->toBe(20000)
        ->and($form->field($raw, ['type' => 'textarea'])->maxlength)->toBeNull() // a key that isn't limited
        ->and($form->field($text, ['maxlength' => 50, 'type' => 'text'])->maxlength)->toBe(50)
        ->and($form->field('settings.general.require.approval', ['type' => 'yes_no'])->maxlength)->toBeNull()
        ->and($form->build())->toContain('maxlength="20000"');
});

test('a field that is not a setting field is left visible', function () {
    // normalizeFieldIsHidden() reads depends_on, which only a SettingField has. It runs
    // from field(), so the form's own fields always qualify — this is the guard for a
    // form that overrides fieldClass().
    $form = new SettingForm([]);
    $field = new Field(['name' => 'custom_setting', 'type' => 'text']);

    protectedMethod(SettingForm::class, 'normalizeFieldIsHidden')->invoke($form, $field);

    expect($field->is_hidden)->not->toBeTrue();
});
