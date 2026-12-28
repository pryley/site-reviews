<?php

/*
 * Boots the builders wp-env instance (tests/builders/.wp-env.json) with one real page builder
 * loaded for this process. `make test:builders` unpacks the builders from tests/bin/zips and
 * runs this suite once per builder, named by the BUILDER environment variable.
 *
 * The builder is not activated: the mu-plugin answers the theme and plugin options for this
 * process from the constants below, so the next run starts from the same site.
 */

$builders = [
    'avada' => [
        'loaded' => 'FUSION_BUILDER_VERSION',
        'plugins' => ['fusion-builder/fusion-builder.php', 'fusion-core/fusion-core.php'],
        'theme' => 'Avada',
    ],
    'breakdance' => [
        'loaded' => '__BREAKDANCE_VERSION',
        'plugins' => ['breakdance/plugin.php'],
    ],
    'bricks' => [
        'loaded' => 'BRICKS_VERSION',
        'theme' => 'bricks',
    ],
    'divi' => [
        'loaded' => 'ET_BUILDER_VERSION',
        'theme' => 'Divi',
    ],
    'elementor' => [
        'loaded' => 'ELEMENTOR_VERSION',
        'plugins' => ['elementor/elementor.php'],
    ],
    'elementor-pro' => [
        'loaded' => 'ELEMENTOR_PRO_VERSION',
        'plugins' => ['elementor/elementor.php', 'elementor-pro/elementor-pro.php', 'woocommerce/woocommerce.php'],
    ],
    'flatsome' => [
        'loaded' => 'UX_BUILDER_VERSION',
        'theme' => 'flatsome',
    ],
    'wpbakery' => [
        'loaded' => 'WPB_VC_VERSION',
        'plugins' => ['js_composer/js_composer.php'],
    ],
];

$builder = (string) getenv('BUILDER');
if (!isset($builders[$builder])) {
    fwrite(STDOUT, implode(PHP_EOL, [
        'This suite runs once per page builder. Run it with:',
        '    make test:builders',
        '',
    ]));
    exit(1);
}

define('GLSR_TEST_WITHOUT_STUBS', true);
define('FLATSOME_TESTSUITE', true); // loads the UX Builder without a request for its editor
if (isset($builders[$builder]['plugins'])) {
    define('GLSR_TEST_PLUGINS', $builders[$builder]['plugins']);
}
if (isset($builders[$builder]['theme'])) {
    define('GLSR_TEST_THEME', $builders[$builder]['theme']);
}

require __DIR__.'/../pest/bootstrap.php';

if (!defined($builders[$builder]['loaded'])) {
    fwrite(STDOUT, implode(PHP_EOL, [
        "The real {$builder} did not load in this WordPress. Run this suite with:",
        '    make test:builders',
        'which unpacks it from tests/bin/zips.',
        '',
    ]));
    exit(1);
}
