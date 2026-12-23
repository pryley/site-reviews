<?php

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Modules\Html\Template;
use GeminiLabs\SiteReviews\Modules\Style;

use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * Template (the strtr interpolator behind every rendered view) — the corners the
 * rendering tests never reach.
 */

beforeEach(fn () => resetPluginState());

test('minified output loses the whitespace between tags and nothing else', function () {
    // :empty in the plugin's CSS only matches when the markup carries no stray
    // whitespace, which is the entire reason minify() exists.
    $html = glsr(Template::class)->build('templates/form/field', [
        'context' => ['class' => 'glsr-field', 'field' => '<input type="text" />'],
    ], true);

    expect($html)->not->toMatch('/>\s+</')
        ->and($html)->toContain('<input type="text" />');
});

test('minified output keeps a line break that is inside text', function () {
    $html = glsr(Template::class)->minify("<p>one\ntwo</p>\r\n<p>\n</p>");

    expect($html)->toBe("<p>one\ntwo</p><p></p>");
});

test('a list of templates renders each entry, skipping anything that is not one', function () {
    // renderMultiple() drives the review-list templates: one data array per entry, echoed in
    // order. A non-array entry (a filter gone wrong) is skipped rather than fatal.
    ob_start();
    glsr(Template::class)->renderMultiple('templates/form/field', [
        ['context' => ['class' => 'first-field', 'field' => '<input />']],
        'not-an-array',
        ['context' => ['class' => 'second-field', 'field' => '<input />']],
    ]);
    $html = (string) ob_get_clean();

    expect($html)->toContain('first-field')
        ->toContain('second-field')
        ->and($html)->not->toContain('not-an-array');
});

test('template data that is not an array is discarded, not fatal', function () {
    // A filter that mangles the context into a string must not take the page down.
    $html = glsr(Template::class)->build('templates/form/field', [
        'context' => 'mangled-by-a-filter',
    ]);

    expect($html)->toContain('data-field'); // rendered, with nothing interpolated
});

test('a substituted value is not scanned for tags', function () {
    // Review content is a visitor's text. A tag written in it must stay text, in
    // either grammar, whatever the order of the context keys.
    $text = glsr(Template::class)->interpolateContext('{{ content }} / {secret}', [
        'content' => '{secret} and {{ secret }}',
        'secret' => 'expanded',
    ]);

    expect($text)->toBe('{secret} and {{ secret }} / expanded');
});

test('a tag no value fills is removed, unless the template has no context at all', function () {
    expect(glsr(Template::class)->interpolateContext('{{ known }}|{{ unknown }}', ['known' => 'x']))->toBe('x|')
        ->and(glsr(Template::class)->interpolateContext('{{ known }}|{{ unknown }}'))->toBe('{{ known }}|{{ unknown }}')
        ->and(glsr(Template::class)->interpolateContext('{known}|{unknown}|{{{ data.x }}}|{Not a tag}', ['known' => 'x']))->toBe('x||{{{ data.x }}}|{Not a tag}')
        ->and(glsr(Template::class)->interpolateContext('{known}|{unknown}'))->toBe('{known}|{unknown}');
});

test('a tag is filled in either spelling and with any spacing', function () {
    $text = glsr(Template::class)->interpolateContext('{title}|{{ title }}|{{title}}|{{  title  }}|{my-field}|{{ review.rating }}', [
        'my-field' => 'Blue',
        'review.rating' => '5',
        'title' => 'Great',
    ]);

    expect($text)->toBe('Great|Great|Great|Great|Blue|5');
});

test('a tag beside a brace of JSON is filled', function () {
    $text = glsr(Template::class)->interpolateContext('{"a":{{ id }}} {"b":{id}} {"c":{"d":1}}', ['id' => '7']);

    expect($text)->toBe('{"a":7} {"b":7} {"c":{"d":1}}');
});

test('an unknown tag with a hyphen is removed', function () {
    expect(glsr(Template::class)->interpolateContext('a{no-value}b{{ no-value }}c', ['known' => 'x']))->toBe('abc');
});

test('a tag inside a script or a style is not read', function () {
    $script = "<script>const {id} = x; '{{ id }}'</script>";
    $style = '<style media="all">a{color}</style >';

    expect(glsr(Template::class)->interpolateContext("{$script}{id}{$style}{{ id }}<scripts>{id}", ['id' => '7']))
        ->toBe("{$script}7{$style}7<scripts>7");
});

test('the filters of a template read {tag} where a theme override has {{ tag }}', function () {
    $dir = glsr()->themePath('form');
    $file = "{$dir}/field.php";
    $created = !is_dir($dir);
    wp_mkdir_p($dir);
    file_put_contents($file, '<div>{{ label }}{{field}} {{ data.x }} {{{ data.y }}}</div>');
    $filtered = '';
    add_filter('site-reviews/build/template/form/field', function ($template) use (&$filtered) {
        $filtered = $template;
        return str_replace('{field}', '<b>{field}</b>', $template);
    });
    try {
        $html = glsr(Template::class)->build('templates/form/field', ['context' => ['field' => '<input />', 'label' => 'Name']]);
        expect($filtered)->toBe('<div>{label}{field} {{ data.x }} {{{ data.y }}}</div>')
            ->and($html)->toBe('<div>Name<b><input /></b> {{ data.x }} {{{ data.y }}}</div>');
    } finally {
        unlink($file);
        if ($created) {
            rmdir($dir);
            @rmdir(dirname($dir));
        }
    }
});

test('no template or view of the plugin has a {{ tag }}', function () {
    $found = [];
    foreach (['templates', 'views'] as $folder) {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(glsr()->path($folder), FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_contains($file->getPathname(), '/pages/welcome/') && preg_match('/\{\{ ?[a-z_.]+ ?\}\}/', file_get_contents($file->getPathname()))) {
                $found[] = $file->getPathname();
            }
        }
    }

    expect($found)->toBe([]);
});

test('a template built without a tag it holds doesn\'t print the tag', function () {
    $html = glsr(Template::class)->build('templates/form/type-checkbox', [
        'context' => ['class' => 'a', 'id' => 'b', 'input' => '<input />', 'text' => 'c'],
    ]);

    expect($html)->not->toContain('{')
        ->and($html)->toContain('<label class="" for="b">');
});

test('source() answers the text of the plugin\'s template', function () {
    expect((new Style())->source('templates/form/field'))->toBe(file_get_contents(glsr()->path('templates/form/field.php')))
        ->and((new Style())->source('templates/not-a-template'))->toBe('');
});

test('source() follows the style, name by name', function () {
    // Each name resolves on its own: a styled file where the style has one, the
    // style's base file for a field_* wrapper, the plugin's file otherwise.
    $style = new Style('contact_form_7');

    expect($style->source('templates/form/field'))->toBe(file_get_contents(glsr()->path('views/styles/contact_form_7/field.php')))
        ->and($style->source('templates/form/field_checkbox'))->toBe(file_get_contents(glsr()->path('views/styles/contact_form_7/field_checkbox.php')))
        ->and($style->source('templates/form/field_toggle'))->toBe(file_get_contents(glsr()->path('views/styles/contact_form_7/field_toggle.php')))
        ->and($style->source('templates/form/field-label'))->toBe(file_get_contents(glsr()->path('templates/form/field-label.php')));
});

test('source() is the style\'s, whatever the site\'s style is', function () {
    glsr(OptionManager::class)->set('settings.general.style', 'contact_form_7');

    expect((new Style('default'))->source('templates/form/field'))->toBe(file_get_contents(glsr()->path('templates/form/field.php')));
});

test('source() finds a candidate a filter gives without the views folder', function () {
    add_filter('site-reviews/style/views', fn () => ['styles/contact_form_7/field']);

    expect((new Style())->source('templates/form/field'))->toBe(file_get_contents(glsr()->path('views/styles/contact_form_7/field.php')));
});

test('source() reads the base file where a theme has a copy of a field variant', function () {
    // view() counts the theme's copy, which has no file in the plugin.
    $dir = glsr()->themePath('form');
    $file = "{$dir}/field_email.php";
    $created = !is_dir($dir);
    wp_mkdir_p($dir);
    file_put_contents($file, '<div class="override">{{ field }}</div>');
    try {
        expect((new Style())->source('templates/form/field_email'))->toBe(file_get_contents(glsr()->path('templates/form/field.php')));
    } finally {
        unlink($file);
        if ($created) {
            rmdir($dir);
            @rmdir(dirname($dir));
        }
    }
});

test('source() reads the plugin\'s file where render() would include a theme override', function () {
    // The override may run PHP and follow any grammar; a consumer that fills
    // the template itself gets the plugin's, and the published form the theme's.
    $dir = glsr()->themePath('form');
    $file = "{$dir}/field.php";
    $created = !is_dir($dir);
    wp_mkdir_p($dir);
    file_put_contents($file, '<div class="override">{{ field }}</div>');
    try {
        expect((new Style())->source('templates/form/field'))->toBe(file_get_contents(glsr()->path('templates/form/field.php')))
            ->and(glsr(Template::class)->build('templates/form/field', ['context' => ['field' => '<input />']]))->toBe('<div class="override"><input /></div>');
    } finally {
        unlink($file);
        if ($created) {
            rmdir($dir);
            @rmdir(dirname($dir));
        }
    }
});
