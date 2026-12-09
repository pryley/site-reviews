<?php

/*
 * The rule is driven over a fixture by the real analyser, as SlashedWriteRuleTest does: a call that
 * decodes text another way is an error, and so is Text::decode(), Text::attribute() or a Tag
 * Processor's get_attribute() in a file the rule's configuration doesn't list.
 */

uses()->group('plugin');

/**
 * The lines the rule reports in a fixture class whose run() method holds the body.
 *
 * @param string[] $listedFiles the files the rule lets read an attribute and decode
 *
 * @return int[]
 */
function decodedTextReports(string $body, array $listedFiles = []): array
{
    $dir = sys_get_temp_dir().'/glsr-decodedtext-'.getmypid();
    exec(sprintf('rm -rf %s', escapeshellarg($dir)));
    mkdir("{$dir}/plugin", 0755, true);
    file_put_contents("{$dir}/plugin/Fixture.php", "<?php\n\nnamespace GeminiLabs\\SiteReviews\\Probes;\n\n"
        ."use GeminiLabs\\SiteReviews\\Helpers\\Text;\n\n"
        ."class Fixture\n{\n    public function run(string \$text, \\WP_HTML_Tag_Processor \$processor): void\n    {\n{$body}\n    }\n}\n");
    $root = dirname(__DIR__, 3);
    $files = '['.implode(', ', $listedFiles).']';
    file_put_contents("{$dir}/phpstan.neon", implode("\n", [
        'services:',
        '  -',
        '    class: GeminiLabs\SiteReviews\PhpStan\DecodedTextRule',
        '    arguments:',
        "      attributeFiles: {$files}",
        "      decodeFiles: {$files}",
        '    tags: [phpstan.rules.rule]',
        'parameters:',
        '  level: 0',
        '  paths:',
        "    - {$dir}/plugin",
        '  scanFiles:', // the symbols the fixture names, read without running anything
        "    - {$root}/plugin/Helpers/Text.php",
    ])."\n");
    exec(sprintf('cd %s && XDEBUG_MODE=off %s analyse -c %s -a %s --no-progress --error-format=json 2>/dev/null',
        escapeshellarg($root),
        escapeshellarg("{$root}/vendor/bin/phpstan"),
        escapeshellarg("{$dir}/phpstan.neon"),
        escapeshellarg("{$root}/vendor/autoload.php")
    ), $output);
    $report = json_decode(implode("\n", $output), true) ?: [];
    $lines = [];
    foreach ($report['files'] ?? [] as $data) {
        foreach ($data['messages'] ?? [] as $message) {
            if ('siteReviews.decodedText' === ($message['identifier'] ?? '')) {
                $lines[] = $message['line'];
            }
        }
    }
    sort($lines);
    return $lines;
}

test('a call that decodes text another way is refused, and Text::decode() and get_attribute() are refused in a file that is not listed', function () {
    $body = implode("\n", [ // the line numbers below count from the fixture's first line
        '        html_entity_decode($text); // 11 refused',
        '        wp_specialchars_decode($text); // 12 refused',
        '        htmlspecialchars_decode($text); // 13 refused',
        '        \WP_HTML_Decoder::decode_text_node($text); // 14 refused',
        '        \WP_HTML_Decoder::decode_attribute($text); // 15 refused',
        '        Text::decode($text); // 16 refused here, allowed in a listed file',
        '        Text::attribute($text, \'img\', \'alt\'); // 17 refused here, allowed in a listed file',
        '        $processor->get_attribute(\'alt\'); // 18 refused here, allowed in a listed file',
        '        $processor->get_modifiable_text(); // 19 refused here, allowed in a listed file',
        '        $processor->set_attribute(\'alt\', $text); // 20 it writes',
        '        htmlspecialchars($text); // 21 it encodes',
        '        html_entity_decode($text); // @phpstan-ignore siteReviews.decodedText (22 the ignore on the line)',
    ]);

    expect(decodedTextReports($body))->toBe([11, 12, 13, 14, 15, 16, 17, 18, 19])
        ->and(decodedTextReports($body, ['plugin/Fixture.php']))->toBe([11, 12, 13, 14, 15]);
});
