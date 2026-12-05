<?php

/*
 * The rule is driven over a fixture by the real analyser, as PublicRouteRuleTest does: a REST argument
 * with no maximum is an error until it declares one or its line says only an administrator reaches it.
 */

uses()->group('plugin');

function restArgumentLimitErrors(array $files): array
{
    $dir = sys_get_temp_dir().'/glsr-restargumentlimit-'.getmypid();
    exec(sprintf('rm -rf %s', escapeshellarg($dir)));
    foreach ($files as $relative => $contents) {
        $path = "{$dir}/{$relative}";
        is_dir(dirname($path)) || mkdir(dirname($path), 0755, true);
        file_put_contents($path, $contents);
    }
    file_put_contents("{$dir}/phpstan.neon", implode("\n", [
        'rules:',
        '  - GeminiLabs\SiteReviews\PhpStan\RestArgumentLimitRule',
        'parameters:',
        '  level: 0',
        '  paths:',
        "    - {$dir}/plugin",
    ])."\n");
    $root = dirname(__DIR__, 3);
    exec(sprintf('cd %s && XDEBUG_MODE=off %s analyse -c %s -a %s --no-progress --error-format=json 2>/dev/null',
        escapeshellarg($root),
        escapeshellarg("{$root}/vendor/bin/phpstan"),
        escapeshellarg("{$dir}/phpstan.neon"),
        escapeshellarg("{$root}/vendor/autoload.php")
    ), $output);
    $report = json_decode(implode("\n", $output), true) ?: [];
    $errors = [];
    foreach ($report['files'] ?? [] as $file => $data) {
        foreach ($data['messages'] ?? [] as $message) {
            if (str_starts_with($message['identifier'] ?? '', 'siteReviews.')) { // the fixture names a function and a variable the analyser doesn't know
                $errors[basename($file)][] = sprintf('%d %s', $message['line'], $message['identifier']);
            }
        }
    }
    ksort($errors);
    return $errors;
}

test('a REST argument with no maximum is refused until it declares one, or its line says why', function () {
    $class = fn (string $namespace, string $body) => "<?php\n\nnamespace {$namespace};\n\nclass Probe\n{\n    public function args(): array\n    {\n        return [\n{$body}        ];\n    }\n}\n";
    $args = implode("\n", [
        "            'bounded' => ['maxLength' => 10, 'type' => 'string'],", // line 10
        "            'chosen' => ['enum' => ['a', 'b'], 'type' => 'string'],",
        "            'count' => ['type' => 'integer'],",
        "            'explained' => ['type' => 'string'], // @phpstan-ignore siteReviews.restArgumentLimit (only an administrator reaches the route)",
        "            'list' => ['items' => ['type' => 'integer'], 'maxItems' => 5, 'type' => 'array'],",
        "            'loose' => ['type' => 'string'],", // 15
        "            'nullable' => ['type' => ['null', 'string']],",
        "            'object' => ['additionalProperties' => false, 'maxProperties' => 3, 'type' => 'object'],",
        "            'open' => ['maxProperties' => 3, 'type' => 'object'],",
        "            'readonly' => ['readonly' => true, 'type' => 'string'],",
        "            'unbounded' => ['items' => ['type' => 'string'], 'type' => 'array'],", // 20: the list and its items
        "            'unread' => ['type' => \$type],",
    ])."\n";
    $meta = "<?php\n\nnamespace GeminiLabs\\SiteReviews\\Commands;\n\nclass Meta\n{\n    public function handle(): void\n    {\n"
        ."        foreach ([\n"
        ."            'note' => ['show_in_rest' => ['schema' => ['type' => 'string']], 'type' => 'string'],\n" // line 10: the schema, not the key
        ."            'plain' => ['show_in_rest' => true, 'type' => 'string'],\n" // 11: the key is its own schema
        ."            'sized' => ['show_in_rest' => ['schema' => ['maxLength' => 10, 'type' => 'string']], 'type' => 'string'],\n"
        ."        ] as \$key => \$args) {\n"
        ."            register_post_meta('post', \$key, \$args);\n"
        ."        }\n    }\n}\n";

    $errors = restArgumentLimitErrors([
        'plugin/Controllers/Api/Version1/Probe.php' => $class('GeminiLabs\SiteReviews\Controllers\Api\Version1', $args),
        'plugin/Commands/Meta.php' => $meta,
        'plugin/Defaults/Probe.php' => $class('GeminiLabs\SiteReviews\Defaults', "            'loose' => ['type' => 'string'],\n"), // not a REST file
    ]);

    expect($errors)->toBe([
        'Meta.php' => ['10 siteReviews.restArgumentLimit', '11 siteReviews.restArgumentLimit'],
        'Probe.php' => [
            '15 siteReviews.restArgumentLimit',
            '16 siteReviews.restArgumentLimit',
            '18 siteReviews.restArgumentLimit',
            '20 siteReviews.restArgumentLimit',
            '20 siteReviews.restArgumentLimit',
        ],
    ]);
});
