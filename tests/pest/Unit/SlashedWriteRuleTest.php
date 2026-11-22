<?php

/*
 * The rule is driven over a fixture by the real analyser, as QuerySqlRuleTest does: a WordPress
 * writer given a value that could hold a backslash without wp_slash() is an error, and so is a
 * wp_slash() given to a method of the Post and Meta classes, which slash the value. The two return type
 * extensions run with it, so a value Arr::getAs() or Cast::to() casts is read as its cast.
 */

uses()->group('plugin');

/**
 * The lines the rule reports in a fixture class whose run() method holds the body, with how many
 * times each is reported.
 *
 * @return array<int, int>
 */
function slashedWriteReports(string $body): array
{
    $dir = sys_get_temp_dir().'/glsr-slashedwrite-'.getmypid();
    exec(sprintf('rm -rf %s', escapeshellarg($dir)));
    mkdir("{$dir}/plugin", 0755, true);
    file_put_contents("{$dir}/plugin/Fixture.php", "<?php\n\nnamespace GeminiLabs\\SiteReviews\\Probes;\n\n"
        ."use GeminiLabs\\SiteReviews\\Database\\PostMeta;\n\n"
        ."class Fixture\n{\n    public function run(string \$text, int \$id, array \$ids, PostMeta \$meta): void\n    {\n{$body}\n    }\n}\n");
    $root = dirname(__DIR__, 3);
    file_put_contents("{$dir}/phpstan.neon", implode("\n", [
        'rules:',
        '  - GeminiLabs\SiteReviews\PhpStan\SlashedWriteRule',
        'services:',
        '  -',
        '    class: GeminiLabs\SiteReviews\PhpStan\ArrGetAsReturnTypeExtension',
        '    tags: [phpstan.broker.dynamicStaticMethodReturnTypeExtension]',
        '  -',
        '    class: GeminiLabs\SiteReviews\PhpStan\CastReturnTypeExtension',
        '    tags: [phpstan.broker.dynamicStaticMethodReturnTypeExtension]',
        'parameters:',
        '  level: 0',
        '  paths:',
        "    - {$dir}/plugin",
        '  scanFiles:', // the symbols the fixture names, read without running anything
        "    - {$root}/helpers.php",
        "    - {$root}/plugin/Database/Meta.php",
        "    - {$root}/plugin/Database/Post.php",
        "    - {$root}/plugin/Database/PostMeta.php",
        "    - {$root}/plugin/Database/TermMeta.php",
        "    - {$root}/plugin/Helpers/Arr.php",
        "    - {$root}/plugin/Helpers/Cast.php",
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
            if ('siteReviews.slashedWrite' !== ($message['identifier'] ?? '')) {
                continue; // level 0 also reports the WordPress functions the fixture calls as unknown
            }
            $lines[$message['line']] = ($lines[$message['line']] ?? 0) + 1;
        }
    }
    ksort($lines);
    return $lines;
}

test('a writer given a value that could hold a backslash is refused unless the value is slashed, and the Post and Meta classes refuse a slashed value', function () {
    $body = implode("\n", [ // the line numbers below count from the fixture's first line
        '        update_post_meta($id, \'a\', $text); // 11 refused: a string',
        '        update_post_meta($id, \'a\', wp_slash($text)); // 12',
        '        update_post_meta($id, \'a\', 5); // 13 an int',
        '        update_post_meta($id, \'a\', \'plain\'); // 14 a literal with no backslash',
        '        update_post_meta($id, \'a\', \'C:\\\\Users\'); // 15 refused: a literal with a backslash',
        '        update_post_meta($id, \'a\', [\'n\' => 1, \'s\' => \'x\']); // 16',
        '        update_post_meta($id, \'a\', [\'n\' => 1, \'s\' => $text]); // 17 refused',
        '        delete_post_meta($id, \'a\'); // 18 no value',
        '        delete_post_meta($id, \'a\', $text); // 19 refused',
        '        wp_update_user([\'ID\' => $id, \'display_name\' => $text]); // 20 refused',
        '        wp_set_object_terms($id, array_map(\'intval\', $ids), \'tax\'); // 21 int[]',
        '        update_metadata_by_mid(\'post\', $id, $text); // 22 not an unslashing writer',
        '        wp_update_attachment_metadata($id, [\'file\' => $text]); // 23 WordPress calls it with unslashed data',
        '        glsr(PostMeta::class)->set($id, \'a\', $text); // 24',
        '        glsr(PostMeta::class)->set($id, \'a\', wp_slash($text)); // 25 refused',
        '        glsr(\'Database\\PostMeta\')->set($id, \'a\', wp_slash($text)); // 26 refused',
        '        $meta->set($id, \'a\', wp_slash($text)); // 27 refused: a typed variable',
        '        media_handle_sideload([], $id, $text); // 28 refused',
        '        update_user_option($id, \'a\', $text); // 29 refused',
        '        wp_insert_term($text, \'tax\', [\'description\' => $text]); // 30 refused twice',
        '        wp_add_object_terms($id, $text, \'tax\'); // 31 refused',
        '        wp_add_post_tags($id, $text); // 32 refused',
        '        wp_set_post_categories($id, array_map(\'intval\', $ids)); // 33 int[]',
        '        update_site_meta($id, \'a\', $text); // 34 refused',
        '        add_site_meta($id, \'a\', wp_slash($text)); // 35',
        '        delete_site_meta($id, \'a\', $text); // 36 refused',
        '        wp_create_term($text, \'tax\'); // 37 refused',
        '        wp_create_category($text); // 38 refused',
        '        wp_insert_category([\'cat_name\' => $text]); // 39 refused',
        '        wp_update_category([\'cat_ID\' => $id, \'cat_name\' => wp_slash($text)]); // 40 refused: the slash goes around the whole array',
        '        media_sideload_image(\'https://example.org/a.jpg\', $id, $text); // 41 refused',
        '        wp_insert_link([\'link_name\' => $text]); // 42 refused',
        '        wp_update_link([\'link_id\' => $id, \'link_name\' => $text]); // 43 refused',
        '        wp_update_nav_menu_item($id, 0, [\'menu-item-title\' => $text]); // 44 refused',
        '        update_post_meta($id, \'a\', $text); // @phpstan-ignore siteReviews.slashedWrite (45 the ignore on the line)',
        '        // @phpstan-ignore siteReviews.slashedWrite (47 the ignore line above the call)',
        '        update_post_meta($id, \'a\', $text);',
        '        update_post_meta($id, \'a\', \GeminiLabs\SiteReviews\Helpers\Arr::getAs(\'int\', $ids, \'n\')); // 48 an int, read through the extension',
        '        update_post_meta($id, \'a\', \GeminiLabs\SiteReviews\Helpers\Arr::getAs(\'string\', $ids, \'n\')); // 49 refused: a string',
        '        update_post_meta($id, \'a\', \GeminiLabs\SiteReviews\Helpers\Cast::to(\'float\', $text)); // 50 a float',
        '        update_post_meta($id, \'a\', \GeminiLabs\SiteReviews\Helpers\Arr::getAs($text, $ids, \'n\')); // 51 refused: a cast named at runtime',
        '        glsr(\GeminiLabs\SiteReviews\Database\TermMeta::class)->set($id, \'a\', wp_slash($text)); // 52 refused: a child of Meta',
        '        glsr(PostMeta::class)->setPrefixed($id, \'a\', wp_slash($text)); // 53 refused',
        '        glsr(\GeminiLabs\SiteReviews\Database\Post::class)->update($id, wp_slash([\'post_title\' => $text])); // 54 refused',
        '        glsr(\'Database\\Post\')->create(wp_slash([\'post_title\' => $text])); // 55 refused',
        '        glsr(\GeminiLabs\SiteReviews\Database\Post::class)->update($id, [\'post_title\' => $text]); // 56',
        '        glsr(PostMeta::class)->get($id, wp_slash($text)); // 57 a method that slashes nothing',
        '        glsr(\GeminiLabs\SiteReviews\Database\Post::class)->relate($id, wp_slash($ids)); // 58 refused',
        '        glsr(PostMeta::class)->add($id, \'a\', wp_slash($text)); // 59 refused',
        '        glsr(PostMeta::class)->addPrefixed($id, \'a\', wp_slash($text)); // 60 refused',
    ]);

    expect(slashedWriteReports($body))->toBe([
        11 => 1, 15 => 1, 17 => 1, 19 => 1, 20 => 1, 25 => 1, 26 => 1, 27 => 1, 28 => 1, 29 => 1, 30 => 2,
        31 => 1, 32 => 1, 34 => 1, 36 => 1, 37 => 1, 38 => 1, 39 => 1, 40 => 1, 41 => 1, 42 => 1, 43 => 1, 44 => 1,
        49 => 1, 51 => 1, 52 => 1, 53 => 1, 54 => 1, 55 => 1, 58 => 1, 59 => 1, 60 => 1,
    ]);
});
