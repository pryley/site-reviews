<?php

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Modules\Encryption;
use GeminiLabs\SiteReviews\Modules\Html\Form;
use GeminiLabs\SiteReviews\Modules\Style;
use GeminiLabs\SiteReviews\Modules\Html\ReviewForm;

uses()->group('plugin');

test('a form whose fields are all filtered away still renders its shell', function () {
    // Every field is stripped by the site-reviews/form/build/fields filter below, so this is a
    // golden of the WRAPPER: the form element, the message container and the submit button — the
    // parts an addon that replaces the fields still depends on.
    expect(buildForm([
            'button_text' => 'Test',
            'button_text_loading' => 'Please wait',
            'class' => 'test-form',
        ]))->toEqual('<div class="glsr-form-wrap">'.
            '<form class="glsr-form test-form" method="post" enctype="multipart/form-data">'.
                '<div class="glsr-form-message"></div>'.
                '<div data-field="submit-button">'.
                    '<div class="wp-block-buttons is-layout-flex">'.
                        '<div class="wp-block-button">'.
                            '<button type="submit" class="glsr-button wp-block-button__link wp-element-button" aria-busy="false" data-loading="Please wait">'.
                                'Test'.
                            '</button>'.
                        '</div>'.
                    '</div>'.
                '</div>'.
            '</form>'.
        '</div>');
});

/**
 * A form whose session says the last submission failed — what ReviewForm::loadSession()
 * builds after a validation error, without going through a real submission.
 */
function formWithFailedSession(array $config): Form
{
    return new class($config) extends Form {
        public function __construct(array $config)
        {
            parent::__construct(['id' => 'test-form'], [], $config);
        }

        public function loadSession(array $values): void
        {
            $this->session = glsr()->args([
                'errors' => ['pet_name' => ['Please name the pet']],
                'failed' => true,
                'message' => 'The submission failed.',
                'values' => ['pet_name' => 'Rex'],
            ]);
        }
    };
}

test('fields are reachable by position, by name, and not otherwise', function () {
    $form = new Form(['id' => 'test-form'], [], [
        'pet_name' => ['type' => 'text'],
    ]);

    expect($form->args()->id)->toBe('test-form');
    expect($form[0]->original_name)->toBe('form_signature'); // signing prepends its field
    expect($form[1]->original_name)->toBe('pet_name');       // by position
    expect($form['pet_name']->original_name)->toBe('pet_name'); // by name
    expect($form[99])->toBeNull();
    expect($form['no_such_field'])->toBeNull();
});

test('a failed submission is worn by the form, the message, and the field', function () {
    $form = formWithFailedSession(['pet_name' => ['type' => 'text']]);

    expect($form->session()->message)->toBe('The submission failed.');
    expect($form['pet_name']->errors)->toBe(['Please name the pet']);
    expect($form['pet_name']->value)->toBe('Rex'); // what they typed is not thrown away

    $html = $form->build();
    expect($html)->toContain('glsr-form-is-invalid')   // the form wears the error class
        ->toContain('glsr-form-failed')                // so does the message container
        ->toContain('The submission failed.');
});

test('session storage opt-in marks the form for the javascript', function () {
    glsr(OptionManager::class)->set('settings.forms.session_storage', 'yes');

    $form = new Form([], [], ['pet_name' => ['type' => 'text']]);

    expect($form->build())->toContain('glsr-persist-data');
});

test('the captcha placement above the button is honoured', function () {
    glsr(OptionManager::class)->set('settings.forms.captcha.placement', 'above');

    $form = new Form([], [], ['pet_name' => ['type' => 'text']]);

    expect($form->build())->toContain('type="submit"'); // built through the `above` branch
});

test('a condition on a field that does not exist is ignored, not a hidden field', function () {
    // A site owner's typo in a condition must not silently hide the field it was typed on.
    $form = new Form([], [], [
        'shown' => ['type' => 'text', 'conditions' => 'all|ghost:equals:yes'],
    ]);

    expect($form['shown']->is_hidden)->toBeFalsy();
});

test('a condition that does not hold hides the field', function () {
    $form = new Form([], [], [
        'toggle' => ['type' => 'text'],
        'dependent' => ['type' => 'text', 'conditions' => 'all|toggle:equals:yes'],
    ]);

    expect($form['dependent']->is_hidden)->toBeTrue();
});

test('an any-criteria condition passes when one of its conditions holds', function () {
    $form = new Form([], [], [
        'toggle' => ['type' => 'text'],
        'dependent' => ['type' => 'text', 'conditions' => 'any|ghost:equals:yes|toggle:equals:no'],
    ]);

    // the ghost condition is ignored (its field does not exist), which satisfies "any"
    expect($form['dependent']->is_hidden)->toBeFalsy();
});

test('a choice field is re-checked from the session, when the session can say', function () {
    $config = [
        'accept' => ['type' => 'checkbox', 'value' => 'yes'],
        'many' => ['type' => 'checkbox', 'options' => ['a' => 'A', 'b' => 'B']], // value is an array
    ];

    $checked = new Form([], ['accept' => 'yes'], $config);
    expect($checked['accept']->checked)->toBeTrue();

    $unchecked = new Form([], [], $config); // nothing in the session: leave the defaults be
    expect($unchecked['accept']->checked)->toBeFalsy();
});

test('an option, a checkbox and a condition whose value holds markup characters are matched as typed', function () {
    // The compared values are characters on both sides (text, never text-plain), so a browser's
    // submission of Tom & Jerry meets the option key Tom & Jerry with ===.
    $options = ['Tom & Jerry' => 'Tom & Jerry', 'a <3 b "quoted"' => 'a <3 b "quoted"', 'plain' => 'Plain']; // a < before a letter is a tag start to text, so a value can't hold one
    $config = [
        'pick' => ['type' => 'select', 'options' => $options],
        'many' => ['type' => 'checkbox', 'options' => $options],
        'accept' => ['type' => 'checkbox', 'value' => 'I <3 it & more'],
        'dependent' => ['type' => 'text', 'conditions' => 'all|pick:equals:a <3 b "quoted"'],
        'contains' => ['type' => 'text', 'conditions' => 'all|many:contains:Tom & Jerry'],
    ];
    $form = new Form([], ['accept' => 'I <3 it & more', 'many' => ['Tom & Jerry'], 'pick' => 'a <3 b "quoted"'], $config);

    expect($form['accept']->checked)->toBeTrue()
        ->and($form['dependent']->is_hidden)->toBeFalsy()
        ->and($form['contains']->is_hidden)->toBeFalsy();
    $html = $form->build();
    expect($html)->toContain('<option selected value="a &lt;3 b &quot;quoted&quot;">')
        ->and($html)->toContain('checked name="site-reviews[many][]" value="Tom &amp; Jerry"')
        ->and($html)->toContain('<option value="Tom &amp; Jerry">');

    $other = new Form([], ['pick' => 'Tom & Jerry'], $config);
    expect($other['dependent']->is_hidden)->toBeTrue();
});

test('the loading text of the submit button is text in an attribute, whatever the setting holds', function () {
    $html = buildForm(['button_text' => 'Send', 'button_text_loading' => 'Wait "ok" <span>x</span> & more']);

    expect($html)->toContain('data-loading="Wait &quot;ok&quot; x &amp; more"')
        ->and($html)->not->toContain('<span>x</span>');
});

test('a hidden field keeps the value the form gave it after a failed submission', function () {
    glsr()->sessionSet('form_invalid', true);
    glsr()->sessionSet('form_values', ['assigned_posts' => '99', 'title' => 'My title']);

    $form = new ReviewForm(['assigned_posts' => '13']);
    $signed = unserialize((string) glsr(Encryption::class)->decrypt($form['form_signature']->value));
    glsr()->sessionClear();

    expect($form['assigned_posts']->value)->toBe('13')
        ->and($signed['assigned_posts'])->toBe('13')
        ->and($form['title']->value)->toBe('My title'); // a visible field is still filled in again
});

test('a form shown after a failed submission keeps the referer its first form signed', function () {
    $before = fn () => 'https://example.org/before';
    add_filter('site-reviews/review-form/referer', $before);
    $first = new ReviewForm();
    remove_filter('site-reviews/review-form/referer', $before);
    glsr()->sessionSet('form_invalid', true);
    glsr()->sessionSet('form_values', [
        '_referer' => 'https://example.org/elsewhere', // as the failed submission sent it
        'form_signature' => $first['form_signature']->value,
    ]);

    $second = new ReviewForm();
    glsr()->sessionClear();

    expect($second['_referer']->value)->toBe('https://example.org/before');
});

test('a hidden field takes the value a form is built with', function () {
    // An edit form is built with the values of the review it edits.
    $form = new ReviewForm(['assigned_posts' => '13'], ['assigned_posts' => '99']);

    expect($form['assigned_posts']->value)->toBe('99');
});

test('a plain subclass gets its hidden config as hidden fields', function () {
    // configHidden() without allowedHiddenFieldOverrides(): every entry becomes a hidden
    // field, sorted into hidden(), and grouped by fieldsFor().
    $form = new class() extends Form {
        public function configHidden(): array
        {
            return ['token' => 'abc123'];
        }
    };

    expect($form['token']->original_type)->toBe('hidden')
        ->and($form['token']->value)->toBe('abc123');
    expect($form->fieldsFor('no-such-group'))->toBe([]);
});

test('a raw field keeps the id it was given', function () {
    // normalizeFieldId() prefixes field ids with the form id, except on raw fields —
    // they render bare elements whose id the caller owns.
    $form = new Form(['id' => 'test-form'], [], [
        'plain' => ['type' => 'text', 'id' => 'prefix-me'],
        'raw' => ['type' => 'text', 'id' => 'keep-me', 'is_raw' => true],
    ]);

    expect($form['plain']->id)->toBe('test-formprefix-me'); // Str::prefix, no separator
    expect($form['raw']->id)->toBe('keep-me');
});

test('a visible field may override its hidden namesake', function () {
    // ReviewForm always plants assigned_posts as a hidden field; a form customisation that
    // adds a VISIBLE assigned_posts field (letting the visitor pick the page) must win, or
    // the form would post two values for one name.
    $filter = fn ($config) => $config + [
        'assigned_posts' => ['options' => ['1' => 'One'], 'type' => 'select'],
    ];
    add_filter('site-reviews/review-form/config', $filter);
    try {
        $form = new ReviewForm();
    } finally {
        remove_filter('site-reviews/review-form/config', $filter);
    }

    expect($form['assigned_posts']->original_type)->toBe('select');
    $hiddenNames = array_map(fn ($field) => $field->original_name, $form->hidden());
    expect($hiddenNames)->not->toContain('assigned_posts');
});

function buildForm(array $args = []): string
{
    removeFormFields();
    $form = new Form($args);
    $html = $form->build();
    restoreFormFields();
    $parts = preg_split('/\R/', $html);
    $parts = array_map('trim', $parts);
    $html = implode('', $parts);
    return $html;
}

/**
 * The same Closure instance every time: remove_filter() can only find the exact callback it was
 * given.
 */
function emptyFieldsFilter(): \Closure
{
    static $filter;
    return $filter ??= fn () => '';
}

function removeFormFields(): void
{
    add_filter('site-reviews/form/build/fields', emptyFieldsFilter(), 10);
}

function restoreFormFields(): void
{
    remove_filter('site-reviews/form/build/fields', emptyFieldsFilter(), 10);
}

test('a custom field implementation without conditions is left alone', function () {
    // An addon can hand the form its own FieldContract through the fields filter; one whose
    // conditions() answers nothing at all must be skipped by the condition pass, not hidden.
    $custom = new class(['name' => 'custom_field', 'type' => 'text']) extends GeminiLabs\SiteReviews\Modules\Html\Field {
        public function conditions(): array
        {
            return [];
        }
    };
    add_filter('site-reviews/form/fields/all', fn (array $fields) => [...$fields, $custom]);

    $form = new Form(['id' => 'glsr-conditions-form']);

    expect($form['custom_field']->is_hidden)->not->toBeTrue();
});

/*
 * Grouped rendering: fields that share a group render inside a fieldset
 * carrying the group as data-group. Nothing in the plugin sets a group on
 * a review-form field, so the first of these is the guarantee that
 * matters — every form that exists renders what it rendered before.
 */

test('a form that groups nothing renders no fieldset at all', function () {
    $form = new Form([], [], [
        'pet_name' => ['type' => 'text'],
        'pet_age' => ['type' => 'text'],
    ]);

    expect($form->build())->not->toContain('<fieldset')
        ->not->toContain('data-group');
});

test('a run of same-group fields renders inside a fieldset carrying the group', function () {
    $form = new Form([], [], [
        'step_one' => ['type' => 'text', 'group' => 'page_1'],
        'step_two' => ['type' => 'text', 'group' => 'page_1'],
        'step_three' => ['type' => 'text', 'group' => 'page_2'],
    ]);

    $html = $form->build();

    expect(substr_count($html, '<fieldset'))->toBe(2)
        ->and($html)->toContain('data-group="page_1"')
        ->toContain('data-group="page_2"')
        // Both fields of the first group are inside the first fieldset.
        ->toMatch('~data-group="page_1".*step_one.*step_two.*</fieldset>~s')
        // The groups render in field order.
        ->toMatch('~data-group="page_1".*data-group="page_2"~s');
});

test('an ungrouped field between two groups keeps its own place, unwrapped', function () {
    $form = new Form([], [], [
        'first' => ['type' => 'text', 'group' => 'page_1'],
        'loose' => ['type' => 'text'],
        'last' => ['type' => 'text', 'group' => 'page_2'],
    ]);

    $html = $form->build();

    expect(substr_count($html, '<fieldset'))->toBe(2)
        ->and($html)->toMatch('~data-group="page_1".*</fieldset>.*\[loose\].*<fieldset~s');
});

test('a group interrupted and resumed renders twice, in field order', function () {
    // A map keyed by group would silently drop the first run; the render
    // follows the order the author gave.
    $form = new Form([], [], [
        'a' => ['type' => 'text', 'group' => 'page_1'],
        'b' => ['type' => 'text', 'group' => 'page_2'],
        'c' => ['type' => 'text', 'group' => 'page_1'],
    ]);

    $html = $form->build();

    expect(substr_count($html, '<fieldset'))->toBe(3)
        ->and(substr_count($html, 'data-group="page_1"'))->toBe(2)
        ->and($html)->toMatch('~\[a\].*\[b\].*\[c\]~s');
});

test('the fieldset wears the style pack class, and drops the attribute without one', function () {
    $form = new Form([], [], [
        'field' => ['type' => 'text', 'group' => 'page_1'],
    ]);

    // The default pack sets no fieldset class, so no empty class attribute.
    expect($form->build())->toContain('<fieldset data-group="page_1">');

    // A pack that does set one: the Style is a singleton built from the
    // config, so the config is what a pack changes.
    $filter = fn (array $config) => array_replace_recursive($config, [
        'classes' => ['fieldset' => 'form-group'],
    ]);
    add_filter('site-reviews/config/styles/default', $filter);
    glsr()->bind(Style::class, null, true); // singleton() early-returns; bind drops the instance
    $html = (new Form([], [], ['field' => ['type' => 'text', 'group' => 'page_1']]))->build();
    remove_filter('site-reviews/config/styles/default', $filter);
    glsr()->bind(Style::class, null, true);

    expect($html)->toContain('<fieldset class="form-group" data-group="page_1">');
});

test('the per-group filter receives the group and can add to what it contains', function () {
    $seen = [];
    $filter = function (array $args, string $group) use (&$seen) {
        $seen[] = $group;
        $args['text'] = "<legend>{$group}</legend>".$args['text'];
        return $args;
    };
    add_filter('site-reviews/form/build/fieldset', $filter, 10, 2);
    $html = (new Form([], [], [
        'a' => ['type' => 'text', 'group' => 'page_1'],
        'b' => ['type' => 'text', 'group' => 'page_2'],
    ]))->build();
    remove_filter('site-reviews/form/build/fieldset', $filter, 10);

    expect($seen)->toBe(['page_1', 'page_2'])
        ->and($html)->toMatch('~<fieldset data-group="page_1"><legend>page_1</legend>~');
});
