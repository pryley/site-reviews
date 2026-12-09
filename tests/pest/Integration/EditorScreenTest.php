<?php

use GeminiLabs\SiteReviews\Commands\UpdateReview;
use GeminiLabs\SiteReviews\Controllers\EditorController;
use GeminiLabs\SiteReviews\Controllers\FlyoutController;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Licensing\License;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Tests\FakeLicense;

use function GeminiLabs\SiteReviews\Tests\createPost;
use function GeminiLabs\SiteReviews\Tests\createReview;
use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

/*
 * The review editor screen, and the help menu that floats over the plugin's admin pages.
 *
 * A review is not a post, and the editor must be talked out of treating it like one: the media
 * library, visual editor and shortcode buttons do not belong when moderating a stranger's opinion,
 * and the stock "Post published"/"Post updated" messages say the wrong word.
 *
 * Everything turns on WHICH SCREEN we are on — easy to get subtly wrong, and the cost is a filter
 * firing on someone else's editor:
 *
 *   isReviewEditor()    base === 'post' AND id === 'site-review' AND post_type === 'site-review'
 *   the flyout          base !== 'post', and the post type starts with 'site-review'
 *
 * glsr_current_screen() falls back to an object of empty strings when there is no screen, which
 * makes all of this safe to call from a front-end request.
 */

beforeEach(function () {
    resetPluginState();
    wp_set_current_user(createUser(['role' => 'administrator']));
});

afterEach(function () {
    set_current_screen('front');
    unset($GLOBALS['post']);
    glsr(Notice::class)->clear();
    // The container is on the Application singleton, so a binding made in a test outlives it —
    // the transaction cannot roll back an object graph. Put the real License back.
    FakeLicense::$isPremium = false;
    glsr()->bind(License::class, License::class, $shared = true);
});

/**
 * Put us on the review editor: editing one review, on the review post type.
 */
function onReviewEditor(): \WP_Post
{
    $review = createReview();
    set_current_screen(glsr()->post_type);
    get_current_screen()->base = 'post';
    $GLOBALS['post'] = get_post($review->ID);

    return $GLOBALS['post'];
}

function onPostEditor(): \WP_Post
{
    $post = get_post(createPost());
    set_current_screen('post');
    get_current_screen()->base = 'post';
    $GLOBALS['post'] = $post;

    return $post;
}

/**
 * A licence that says what the test needs it to say, without a licence server.
 */
function fakeLicense(bool $isPremium): void
{
    FakeLicense::$isPremium = $isPremium;
    glsr()->bind(License::class, FakeLicense::class, $shared = true);
}

/*
 * What the editor is stripped down to.
 */

test('the content textarea without the rich editor, and the revisions screen, show a review as typed', function () {
    $review = createReview(['content' => 'Tom & Jerry <3 "quotes"', 'title' => 'A & B <3']);
    $page = createPost(['post_content' => 'Page &amp; content', 'post_title' => 'Page &amp; title']);
    add_filter('user_can_richedit', '__return_false');
    try {
        expect(sanitize_post_field('post_content', get_post($review->ID)->post_content, $review->ID, 'edit'))->toBe(esc_textarea('Tom & Jerry <3 "quotes"')) // format_to_edit() encodes the textarea once
            ->and(sanitize_post_field('post_content', get_post($page)->post_content, $page, 'edit'))->toBe(esc_textarea('Page &amp; content')); // everybody else as before
    } finally {
        remove_filter('user_can_richedit', '__return_false');
    }
    $revision = get_post(wp_save_post_revision($review->ID));
    $pageRevision = get_post(wp_save_post_revision($page));
    expect($revision)->toBeInstanceOf(WP_Post::class)
        ->and(apply_filters('_wp_post_revision_field_post_title', $revision->post_title, 'post_title', $revision, 'to'))->toBe('A & B <3')
        ->and(apply_filters('_wp_post_revision_field_post_content', $revision->post_content, 'post_content', $revision, 'to'))->toBe('Tom & Jerry <3 "quotes"')
        ->and(apply_filters('_wp_post_revision_field_post_title', $pageRevision->post_title, 'post_title', $pageRevision, 'to'))->toBe('Page &amp; title');
});

test('the review editor has no media buttons, no tinymce and no quicktags', function () {
    // Somebody moderating a review does not need a media library, and a visual editor would
    // let them silently rewrite what a customer said in rich text.
    onReviewEditor();

    expect(glsr(EditorController::class)->filterEditorSettings([]))->toBe([
        'editor_height' => 300,
        'media_buttons' => false,
        'quicktags' => false,
        'tinymce' => false,
    ]);
});

test('the title input shows a review title as the reviewer typed it, and keeps it on an unchanged save', function () {
    $review = createReview(['title' => 'Fish & Chips > all, 5 < 6, I <3 it']);

    $shown = sanitize_post_field('post_title', get_post($review->ID)->post_title, $review->ID, 'edit');

    expect($shown)->toBe(esc_textarea('Fish & Chips > all, 5 < 6, I <3 it')) // what WordPress prints into the input
        ->and(glsr(EditorController::class)->filterEditPostTitle('Fish &amp; Chips', $review->ID))->toBe('Fish & Chips')
        ->and(glsr(EditorController::class)->filterEditPostTitle('Fish &amp; Chips', createPost()))->toBe('Fish &amp; Chips');
    glsr(ReviewManager::class)->update(new UpdateReview(new Request(['review_id' => $review->ID, 'title' => html_entity_decode($shown, ENT_QUOTES | ENT_HTML5)])));
    expect(glsr_get_review($review->ID)->title)->toBe('Fish &amp; Chips &gt; all, 5 &lt; 6, I &lt;3 it');
});

/*
 * Decision 2: a review's title and content are saved through their read keys on wp_insert_post_data.
 * A posted value that reads the same as the stored row keeps the row's bytes; a changed value stores
 * the key's output. WordPress's own revisions and autosaves are keyed against the review's row.
 */

/**
 * The rows of 9.0 and of 8.3.8 a save may meet, as stored.
 *
 * @return array<string, string>
 */
function storedReviewRows(): array
{
    return [
        'v90-visitor-img' => 'x &lt;img src=x onerror=alert(1)//',
        'v90-amp-quote' => "Tom &amp; Jerry \"ok\" it's",
        'v90-kses-shape' => 'a &lt; b &gt; c and 5 &lt; 6',
        'v838-admin' => 'Tom & Jerry <b>bold</b>',
        'v838-numeric' => 'Fixed &#151; thanks',
        'v838-kses' => 'Tom &amp; Jerry &quot;ok&quot; it&#039;s',
        'v838-link' => 'See <a href="https://example.com/?a=1&amp;b=2">the menu</a>',
        'v838-emoji' => 'Great stay &#x1f600; would return',
    ];
}

/**
 * A review whose wp_posts row holds the bytes as given, written past the keys.
 */
function reviewWithStoredRow(string $title, string $content, string $status = 'pending'): int
{
    global $wpdb;
    $review = createReview(['title' => 'probe', 'content' => 'probe', 'is_approved' => false]);
    $wpdb->update($wpdb->posts, ['post_title' => $title, 'post_content' => $content, 'post_status' => $status], ['ID' => $review->ID]);
    clean_post_cache($review->ID);
    return $review->ID;
}

/**
 * The text as a browser reads a textarea and posts it back, with CRLF.
 */
function postedBack(string $stored): string
{
    return str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", WP_HTML_Decoder::decode_text_node($stored)));
}

test('a status change keeps a stored row byte for byte, for a 9.0 and an 8.3.8 row', function () {
    wp_set_current_user(createUser(['role' => 'administrator']));
    foreach ([false, true] as $kses) {
        $kses ? kses_init_filters() : kses_remove_filters();
        try {
            foreach (storedReviewRows() as $id => $stored) {
                $reviewId = reviewWithStoredRow($stored, $stored);
                $saved = fn (string $field) => wp_unslash(sanitize_post_field($field, wp_slash($stored), $reviewId, 'db')); // what WordPress's own save filters make of the row (convert_invalid_entities() turns &#151; into &#8212;)
                expect(wp_update_post(['ID' => $reviewId, 'post_status' => 'publish'], true))->toBe($reviewId);
                $row = get_post($reviewId);
                $label = "{$id}, kses ".json_encode($kses);
                expect($row->post_status)->toBe('publish', $label)
                    ->and($row->post_title)->toBe($saved('post_title'), $label)
                    ->and($row->post_content)->toBe($saved('post_content'), $label);
                if (!$kses && !str_contains($stored, '&#151;')) {
                    expect($row->post_content)->toBe($stored, $label); // byte for byte
                }
            }
        } finally {
            kses_remove_filters();
        }
    }
});

test('a changed title or content stores the key\'s output, and an emoji is kept on a utf8 column', function () {
    wp_set_current_user(createUser(['role' => 'administrator']));
    $reviewId = reviewWithStoredRow('old title', 'old content');
    $posted = wp_slash(['ID' => $reviewId, 'post_title' => 'x <img src=x onerror=alert(1)//', 'post_content' => "a < b > c and 5 < 6\r\nTom & Jerry"]);

    expect(wp_update_post($posted, true))->toBe($reviewId);
    $row = get_post($reviewId);
    expect($row->post_title)->toBe(glsr(\GeminiLabs\SiteReviews\Modules\Sanitizer::class)->sanitizeTextPlain('x <img src=x onerror=alert(1)//'))
        ->and($row->post_title)->toBe('x &lt;img src=x onerror=alert(1)//') // a bracket that no > closes is text
        ->and($row->post_content)->toBe("a &lt; b &gt; c and 5 &lt; 6\n\nTom &amp; Jerry"); // every line break is a paragraph

    $utf8 = fn ($charset, $table) => $table === $GLOBALS['wpdb']->posts ? 'utf8' : $charset;
    add_filter('pre_get_col_charset', $utf8, 10, 2);
    try {
        $review = createReview(['title' => "Great \u{1F600} shop", 'content' => "Love it \u{1F600} a lot", 'is_approved' => false]);
        expect(wp_update_post(['ID' => $review->ID, 'post_status' => 'publish'], true))->toBe($review->ID);
        $row = get_post($review->ID);
        expect($row->post_title)->toBe('Great &#x1f600; shop')
            ->and($row->post_content)->toBe('Love it &#x1f600; a lot')
            ->and($row->post_status)->toBe('publish');
    } finally {
        remove_filter('pre_get_col_charset', $utf8, 10);
    }
});

test('a save that hands the key\'s output runs the save filters once and keeps every other listener\'s change', function () {
    wp_set_current_user(createUser(['role' => 'administrator']));
    $calls = 0;
    $counter = function ($value) use (&$calls) {
        ++$calls;
        return $value;
    };
    add_filter('content_save_pre', $counter, 20);
    $review = createReview(['title' => 'probe title', 'content' => 'posted content', 'is_approved' => false]);
    remove_filter('content_save_pre', $counter, 20);
    expect($calls)->toBe(1)
        ->and(get_post($review->ID)->post_content)->toBe('posted content');

    foreach ([0, 10] as $priority) {
        $marker = function (array $data) {
            if (glsr()->post_type === ($data['post_type'] ?? '')) {
                $data['post_content'] = wp_slash('SET BY A LISTENER');
            }
            return $data;
        };
        add_filter('wp_insert_post_data', $marker, $priority, 1);
        try {
            $review = createReview(['title' => 'probe title', 'content' => 'posted content', 'is_approved' => false]);
            expect(get_post($review->ID)->post_content)->toBe('SET BY A LISTENER', "create, priority {$priority}");
            $reviewId = reviewWithStoredRow('probe title', 'stored content');
            wp_update_post(wp_slash(['ID' => $reviewId, 'post_content' => 'stored content']), true);
            expect(get_post($reviewId)->post_content)->toBe('SET BY A LISTENER', "unchanged, priority {$priority}");
            $reviewId = reviewWithStoredRow('probe title', 'stored content');
            wp_update_post(wp_slash(['ID' => $reviewId, 'post_content' => 'posted content']), true);
            expect(get_post($reviewId)->post_content)->toBe('SET BY A LISTENER', "changed, priority {$priority}");
            $reviewId = reviewWithStoredRow('probe title', 'stored content');
            wp_update_post(wp_slash(['ID' => $reviewId, 'post_content' => 'posted & content']), true);
            expect(get_post($reviewId)->post_content)->toBe('SET BY A LISTENER', "keyed, priority {$priority}"); // the layer runs first, so every listener's change stands
        } finally {
            remove_filter('wp_insert_post_data', $marker, $priority);
        }
    }
});

test('an autosave of a published review stores the parent\'s bytes for an unchanged field and the key\'s output for a changed one', function () {
    $adminId = createUser(['role' => 'administrator']);
    wp_set_current_user($adminId);
    $stored = 'x &lt;img src=x onerror=alert(1)//';
    $reviewId = reviewWithStoredRow($stored, $stored, 'publish');

    $autosaveId = wp_create_post_autosave([
        'post_ID' => $reviewId,
        'post_author' => $adminId,
        'post_content' => postedBack($stored).' edited',
        'post_title' => glsr(EditorController::class)->filterEditPostTitle($stored, $reviewId),
        'post_type' => glsr()->post_type,
    ]);
    expect($autosaveId)->toBeInt();
    $autosave = get_post($autosaveId);
    expect($autosave->post_type)->toBe('revision')
        ->and($autosave->post_name)->toBe("{$reviewId}-autosave-v1")
        ->and($autosave->post_title)->toBe($stored) // read the same as the review's row
        ->and($autosave->post_content)->toBe('x &lt;img src=x onerror=alert(1)// edited'); // text-plain:multiline of the posted text
    expect(get_post($reviewId)->post_title)->toBe($stored)
        ->and(get_post($reviewId)->post_content)->toBe($stored);

    $revisionId = wp_save_post_revision($reviewId);
    if (is_int($revisionId)) {
        expect(get_post($revisionId)->post_content)->toBe($stored); // a copy of the row keeps its bytes
    }
});

test('everybody else\'s editor is left exactly as it was', function () {
    // wp_editor_settings fires for EVERY editor on the site. A plugin that does not check the
    // screen takes TinyMCE away from the page editor.
    onPostEditor();
    $settings = ['media_buttons' => true, 'tinymce' => true];

    expect(glsr(EditorController::class)->filterEditorSettings($settings))->toBe($settings);
});

test('the review textarea gets a toolbar anchor, and nobody else\'s does', function () {
    // The div is what the `editor-expand` script hangs autosizing off. Without it the textarea
    // does not grow; with it in the wrong editor, somebody else's does something odd.
    onReviewEditor();
    expect(glsr(EditorController::class)->filterEditorTextarea('<textarea id="content"></textarea>'))
        ->toBe('<div id="ed_toolbar"></div><textarea id="content"></textarea>');

    onPostEditor();
    expect(glsr(EditorController::class)->filterEditorTextarea('<textarea id="content"></textarea>'))
        ->toBe('<textarea id="content"></textarea>');

    // and it survives being handed nothing at all, which `the_editor` may do
    expect(glsr(EditorController::class)->filterEditorTextarea(null))->toBe('');
});

/*
 * The messages. WordPress says "Post published." — for a review, every one of those words is
 * wrong, and two of the states (approved, unapproved) are the plugin's own.
 */

test('a saved review says review, not post', function () {
    $post = onReviewEditor();
    $messages = glsr(EditorController::class)->filterUpdateMessages(['post' => ['1' => 'Post updated.']]);

    expect($messages)->toHaveKey(glsr()->post_type)
        ->and($messages['post'])->toBe(['1' => 'Post updated.']); // and nobody else's are touched

    $ours = $messages[glsr()->post_type];
    expect($ours[1])->toContain('Review')       // "Review updated." — not "Post updated."
        ->and($ours[6])->toContain('Review')    // published
        ->and($ours[50])->toContain('approved') // the plugin's own states, which WordPress has no word for
        ->and($ours[51])->not->toBeEmpty()
        ->and($ours[52])->not->toBeEmpty();
    expect($ours[9])->toContain(date_i18n('M j, Y', strtotime($post->post_date))); // scheduled for…
});

test('a review that was not restored to a revision has no restored message', function () {
    onReviewEditor();
    $_GET['revision'] = 'not a revision';

    $messages = glsr(EditorController::class)->filterUpdateMessages([]);

    expect($messages[glsr()->post_type][5])->toBeFalse();
});

test('the messages are not built when there is no post to build them for', function () {
    // post_updated_messages fires on screens with no post — and get_post() then returns null.
    unset($GLOBALS['post']);
    set_current_screen('edit-'.glsr()->post_type);
    $messages = ['post' => ['1' => 'Post updated.']];

    expect(glsr(EditorController::class)->filterUpdateMessages($messages))->toBe($messages);
});

/*
 * Custom fields. The plugin's meta is `_`-prefixed, which WordPress treats as protected and
 * hides — but the whole point of the custom fields feature is that a site owner can SEE it.
 */

test('the plugin\'s own meta is shown on a review, and stays hidden everywhere else', function () {
    onReviewEditor();
    $controller = glsr(EditorController::class);

    expect($controller->filterIsProtectedMeta(true, '_custom_favourite_colour', 'post'))->toBeFalse()
        ->and($controller->filterIsProtectedMeta(true, '_glsr_something', 'post'))->toBeFalse();

    // somebody else's protected meta stays protected, on the review editor too
    expect($controller->filterIsProtectedMeta(true, '_edit_lock', 'post'))->toBeTrue();

    // and on an ordinary post, so does ours — those fields belong to the review screen
    onPostEditor();
    expect($controller->filterIsProtectedMeta(true, '_custom_favourite_colour', 'post'))->toBeTrue();

    // and meta that is not post meta is never ours to unprotect
    onReviewEditor();
    expect($controller->filterIsProtectedMeta(true, '_custom_favourite_colour', 'user'))->toBeTrue();
});

/*
 * The notice on a review that came from somewhere else.
 */

test('a third-party review says the response cannot be published', function () {
    // A review imported from Google or Yelp is a copy of something hosted elsewhere. Writing a
    // public reply to it here would put a reply on the site that the customer will never see,
    // and that the third party does not have — so the response box is disabled, and this is
    // the notice that explains why.
    $review = createReview();
    glsr(ReviewManager::class)->updateRating($review->ID, ['type' => 'google']);
    glsr(\GeminiLabs\SiteReviews\Database\Cache::class)->delete($review->ID, 'reviews');
    set_current_screen(glsr()->post_type);
    get_current_screen()->base = 'post';
    $post = get_post($review->ID);

    ob_start();
    glsr(EditorController::class)->renderReviewNotice($post);
    $html = (string) ob_get_clean();

    expect($html)->toContain('disabled');
});

test('an ordinary local review gets no notice at all', function () {
    $post = onReviewEditor(); // type is '' — written on this site

    ob_start();
    glsr(EditorController::class)->renderReviewNotice($post);

    expect((string) ob_get_clean())->toBe('');
});

/*
 * The flyout.
 */

test('the flyout appears on the plugin\'s screens and nowhere else', function () {
    set_current_screen('edit-'.glsr()->post_type);
    ob_start();
    glsr(FlyoutController::class)->renderFlyout();
    expect((string) ob_get_clean())->not->toBe('');

    // not on the review EDITOR, where the screen is already full
    onReviewEditor();
    ob_start();
    glsr(FlyoutController::class)->renderFlyout();
    expect((string) ob_get_clean())->toBe('');

    // and not on anybody else's list table
    set_current_screen('edit-post');
    ob_start();
    glsr(FlyoutController::class)->renderFlyout();
    expect((string) ob_get_clean())->toBe('');
});

test('the flyout can be switched off', function () {
    set_current_screen('edit-'.glsr()->post_type);
    add_filter('site-reviews/flyoutmenu/enabled', '__return_false');

    ob_start();
    glsr(FlyoutController::class)->renderFlyout();

    expect((string) ob_get_clean())->toBe('');
});

test('a premium licence is not asked to upgrade to premium', function () {
    // The first item is "Upgrade to Premium". Showing it to somebody who has already paid is
    // the kind of thing that gets a plugin uninstalled.
    //
    // The licence is faked through the container rather than by setting up a real one, because
    // License::isPremium() reads License::status(), which asks the licence server — and the
    // subject here is the MENU, not the licensing.
    set_current_screen('edit-'.glsr()->post_type);
    $render = function () {
        ob_start();
        glsr(FlyoutController::class)->renderFlyout();

        return (string) ob_get_clean();
    };

    fakeLicense($isPremium = false);
    expect($render())->toContain('Upgrade to Premium');

    fakeLicense($isPremium = true);
    expect($render())->not->toContain('Upgrade to Premium')
        ->and($render())->toContain('Ask for Help'); // and the rest of the menu is still there
});
