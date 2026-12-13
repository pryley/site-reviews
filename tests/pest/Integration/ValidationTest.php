<?php

use Faker\Factory;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Modules\Honeypot;
use GeminiLabs\SiteReviews\Modules\Validators\BlacklistValidator;
use GeminiLabs\SiteReviews\Modules\Validators\CustomValidator;
use GeminiLabs\SiteReviews\Modules\Validators\DefaultValidator;
use GeminiLabs\SiteReviews\Modules\Validators\DuplicateValidator;
use GeminiLabs\SiteReviews\Modules\Validators\HoneypotValidator;
use GeminiLabs\SiteReviews\Modules\Validators\PermissionValidator;
use GeminiLabs\SiteReviews\Modules\Validators\ReviewLimitsValidator;
use GeminiLabs\SiteReviews\Request;

use function GeminiLabs\SiteReviews\Tests\createUser;
use function GeminiLabs\SiteReviews\Tests\resetPluginState;

use GeminiLabs\SiteReviews\Tests\SubmitsReviews;

// SubmitsReviews carries both the ajax harness (InteractsWithAjax) and the faked request state
// the tests read off $this.
uses(SubmitsReviews::class);

beforeEach(function () {
    resetPluginState();
    $this->setUpSubmitsReviews();
});

afterEach(fn () => $this->tearDownAjax());

test('blacklist validation', function () {
    add_filter('site-reviews/validators', fn () => [
        BlacklistValidator::class,
    ]);
    $blacklist = "xxx\n \napple";
    $response = $this->assertJsonSuccess($this->request());
    expect($response->data->review->is_approved)->toBeTrue();
    expect($response->data->review->status)->toEqual('publish');
    expect($response->data->message)->toEqual($this->messageSuccess);
    glsr(OptionManager::class)->set('settings.forms.blacklist.action', 'reject');
    glsr(OptionManager::class)->set('settings.forms.blacklist.entries', $blacklist);
    glsr(OptionManager::class)->set('settings.forms.blacklist.integration', '');
    $this->assertJsonError($this->request(['content' => 'Give me a xxx!!']));
    $this->assertJsonError($this->request(['email' => 'john@apple.com']));
    $this->assertJsonSuccess($this->request(['email' => 'john@microsoft.com']));
    $this->assertJsonError($this->request(['name' => 'Johnxxx Doe']));
    $this->assertJsonError($this->request(['title' => 'This is a xxx title']));
    glsr(OptionManager::class)->set('settings.forms.blacklist.entries', "{$blacklist}\n{$this->ipaddress}");
    $this->assertJsonError($this->request());
    glsr(OptionManager::class)->set('settings.forms.blacklist.integration', 'comments');
    $this->assertJsonSuccess($this->request());
    update_option('disallowed_keys', $blacklist);
    $this->assertJsonError($this->request(['content' => 'Give me a xxx!!']));
    $this->assertJsonError($this->request(['email' => 'john@apple.com']));
    $this->assertJsonError($this->request(['name' => 'Johnxxx Doe']));
    $this->assertJsonError($this->request(['title' => 'This is a xxx title']));
    update_option('disallowed_keys', "{$blacklist}\n{$this->ipaddress}");
    $response1 = $this->assertJsonError($this->request());
    expect($response1->data->message)->toEqual($this->messageFailedBlacklist);
    update_option('disallowed_keys', $blacklist);
    glsr(OptionManager::class)->set('settings.forms.blacklist.action', 'unapprove');
    $response2 = $this->assertJsonSuccess($this->request(['email' => 'john@apple.com']));
    expect($response2->data->review->is_approved)->toBeFalse();
    expect($response2->data->review->status)->toEqual('pending');
});

test('custom validation', function () {
    add_filter('site-reviews/validators', fn () => [
        CustomValidator::class,
    ]);
    $this->assertJsonSuccess($this->request());
    add_filter('site-reviews/validate/custom', function () {
        return $this->messageFailedCustom;
    });
    $response1 = $this->assertJsonError($this->request());
    expect($response1->data->message)->toEqual($this->messageFailedCustom);
    add_filter('site-reviews/validate/custom', '__return_false', 11);
    $response2 = $this->assertJsonError($this->request());
    expect($response2->data->message)->toEqual($this->messageFailed);
});

test('default validation', function () {
    add_filter('site-reviews/validators', fn () => [
        DefaultValidator::class,
    ]);
    glsr(OptionManager::class)->set('settings.forms.required', ['rating', 'title', 'content', 'name', 'email', 'terms']);
    $response1 = $this->assertJsonError($this->request());
    $response2 = $this->assertJsonSuccess($this->request([
        'content' => $this->faker->sentence(),
        'email' => $this->faker->email(),
        'name' => $this->faker->name(),
        'rating' => 5,
        'terms' => 1,
        'title' => $this->faker->sentence(),
    ]));
    expect((array) $response1->data->errors)->toHaveCount(6);
    expect($response1->data->message)->toEqual($this->messageFailedValidation);
    expect($response2->data->message)->toEqual($this->messageSuccess);
});

test('duplicate validation', function () {
    add_filter('site-reviews/validators', fn () => [
        DuplicateValidator::class,
    ]);
    $request = $this->request([
        'content' => $this->faker->sentence(),
    ]);
    glsr(OptionManager::class)->set('settings.forms.prevent_duplicates', 'yes');
    $response1 = $this->assertJsonSuccess($request);
    $response2 = $this->assertJsonError($request);
    glsr(OptionManager::class)->set('settings.forms.prevent_duplicates', 'no');
    $response3 = $this->assertJsonSuccess($request);
    expect($response1->data->message)->toEqual($this->messageSuccess);
    expect($response2->data->message)->toEqual($this->messageFailedDuplicate);
    expect($response3->data->message)->toEqual($this->messageSuccess);
});

test('multiple validation', function () {
    $this->assertJsonError($this->request());
});

test('honeypot validation', function () {
    add_filter('site-reviews/validators', fn () => [
        HoneypotValidator::class,
    ]);
    $formId = 'glsr-12345678';
    $honeypotHash = glsr(Honeypot::class)->hash($formId);
    $response1 = $this->assertJsonError($this->request());
    $response2 = $this->assertJsonError($this->request(['form_id' => $formId, $honeypotHash => 'x']));
    $response3 = $this->assertJsonSuccess($this->request(['form_id' => $formId, $honeypotHash => '']));
    expect($response1->data->message)->toEqual($this->messageFailedHoneypot);
    expect($response2->data->message)->toEqual($this->messageFailedHoneypot);
    expect($response3->data->message)->toEqual($this->messageSuccess);
});

test('permission validation', function () {
    add_filter('site-reviews/validators', fn () => [
        PermissionValidator::class,
    ]);
    $response1 = $this->assertJsonSuccess($this->request());
    glsr(OptionManager::class)->set('settings.general.require.login', 'yes');
    $response2 = $this->assertJsonError($this->request());
    wp_set_current_user(createUser([
        'role' => 'editor',
    ]));
    $response3 = $this->assertJsonSuccess($this->request([
        '_nonce' => wp_create_nonce('submit-review'),
    ]));
    expect($response1->data->message)->toEqual($this->messageSuccess);
    expect($response2->data->message)->toEqual($this->messageFailedPermission);
    expect($response3->data->message)->toEqual($this->messageSuccess);
});

test('review limits validation', function () {
    add_filter('site-reviews/validators', fn () => [
        ReviewLimitsValidator::class,
    ]);
    $this->assertJsonSuccess($this->request());
    glsr(OptionManager::class)->set('settings.forms.limit', 'ip_address');
    $this->assertJsonError($this->request());
    glsr(OptionManager::class)->set('settings.forms.limit', 'email');
    $request = $this->request([
        'email' => $this->faker->email(),
    ]);
    $this->assertJsonSuccess($request);
    $this->assertJsonError($request);
    glsr(OptionManager::class)->set('settings.forms.limit_whitelist.email', $request['email']);
    $this->assertJsonSuccess($request);
    glsr(OptionManager::class)->set('settings.forms.limit', 'username');
    $this->assertJsonSuccess($this->request());
    wp_set_current_user(createUser([
        'role' => 'editor',
        'user_login' => 'test_user',
    ]));
    $nonce = wp_create_nonce('submit-review');
    $this->assertJsonSuccess($this->request(['_nonce' => $nonce]));
    $this->assertJsonError($this->request(['_nonce' => $nonce]));
    $this->assertJsonError($this->request(['_nonce' => $nonce]));
});

/*
 * The validator machinery itself.
 */

test('a custom validator answers isValid from its filter', function () {
    $validator = new CustomValidator(new Request([]));
    expect($validator->validate()->isValid())->toBeTrue();

    add_filter('site-reviews/validate/custom', '__return_false');
    expect($validator->validate()->isValid())->toBeFalse();
});

test('a validator is not valid until it has run and does not write to the session', function () {
    $validator = new CustomValidator(new Request([]));
    expect($validator->isValid())->toBeFalse();

    add_filter('site-reviews/validate/custom', fn () => 'Not today.');
    expect($validator->validate()->isValid())->toBeFalse()
        ->and($validator->message())->toBe('Not today.')
        ->and(glsr()->session()->cast('form_invalid', 'bool'))->toBeFalse()
        ->and(glsr()->sessionGet('form_message'))->toBe('');
});

test('the form validator stops at the first validator that fails and saves its result for the form', function () {
    $ran = new \ArrayObject();
    add_filter('site-reviews/validate/custom', fn () => 'Not today.');
    add_filter('site-reviews/validate/honeypot', function ($isValid) use ($ran) {
        $ran->append('honeypot');
        return $isValid;
    });
    $command = new \GeminiLabs\SiteReviews\Commands\Review\CreateReview(new Request(['name' => 'Jane']));
    $form = (new \GeminiLabs\SiteReviews\Modules\Validators\ValidateForm())->validate($command, [CustomValidator::class, HoneypotValidator::class]);

    expect($form->isValid())->toBeFalse()
        ->and($form->result()->failed)->toBeTrue()
        ->and($form->result()->message)->toBe('Not today.')
        ->and($ran)->toHaveCount(0)
        ->and(glsr()->session()->cast('form_invalid', 'bool'))->toBeTrue()
        ->and(glsr()->sessionGet('form_message'))->toBe('Not today.')
        ->and(glsr()->session()->array('form_values'))->toHaveKey('name', 'Jane');
});

test('a blacklisted review is flagged in the result and fails only when the action is reject', function () {
    glsr(OptionManager::class)->set('settings.forms.blacklist.entries', 'spamword');
    glsr(OptionManager::class)->set('settings.forms.blacklist.integration', '');
    $command = new \GeminiLabs\SiteReviews\Commands\Review\CreateReview(new Request(['content' => 'It has a spamword in it.']));
    $form = (new \GeminiLabs\SiteReviews\Modules\Validators\ValidateForm())->validate($command, [BlacklistValidator::class]);
    expect($form->isValid())->toBeTrue()
        ->and($form->result()->blacklisted)->toBeTrue();

    glsr(OptionManager::class)->set('settings.forms.blacklist.action', 'reject');
    $form = (new \GeminiLabs\SiteReviews\Modules\Validators\ValidateForm())->validate($command, [BlacklistValidator::class]);
    expect($form->isValid())->toBeFalse()
        ->and($form->result()->blacklisted)->toBeFalse();
});

test('a validator that does not exist, or is not a validator, is logged and skipped', function () {
    $command = new \GeminiLabs\SiteReviews\Commands\Review\CreateReview(new Request([]));
    $validators = ['\GeminiLabs\NoSuch\Validator', Helper::class, CustomValidator::class]; // Helper is a real class with the wrong contract
    $form = glsr(\GeminiLabs\SiteReviews\Modules\Validators\ValidateForm::class)->validate($command, $validators);

    expect($form->isValid())->toBeTrue()
        ->and(glsr(\GeminiLabs\SiteReviews\Modules\Console::class)->get())->toContain('Validator not found [\GeminiLabs\NoSuch\Validator]')
        ->toContain('Validator implementation invalid ['.Helper::class.']');
});

test('review limits can be narrowed to matching assignments', function () {
    // Limiting by email with assignment narrowing: the same person may review
    // DIFFERENT things, but not the same thing twice.
    glsr(OptionManager::class)->set('settings.forms.limit', 'email');
    glsr(OptionManager::class)->set('settings.forms.limit_assignments', ['assigned_posts', 'assigned_terms', 'assigned_users']);
    $postId = \GeminiLabs\SiteReviews\Tests\createPost();
    $termId = \GeminiLabs\SiteReviews\Tests\createTerm(['taxonomy' => glsr()->taxonomy]);
    $userId = createUser();
    \GeminiLabs\SiteReviews\Tests\createReview([
        'email' => 'limited@example.org',
        'assigned_posts' => [$postId],
        'assigned_terms' => [$termId],
        'assigned_users' => [$userId],
    ]);

    $sameThing = new ReviewLimitsValidator(new Request([
        'email' => 'limited@example.org',
        'assigned_posts' => [$postId],
        'assigned_terms' => [$termId],
        'assigned_users' => [$userId],
    ]));
    expect($sameThing->validate()->isValid())->toBeFalse(); // already reviewed this

    $somethingElse = new ReviewLimitsValidator(new Request([
        'email' => 'limited@example.org',
        'assigned_posts' => [\GeminiLabs\SiteReviews\Tests\createPost()],
    ]));
    expect($somethingElse->validate()->isValid())->toBeTrue(); // a different page is a different review
});

test('a limit keyed on a value the visitor left blank lets the review through', function () {
    // Limiting by email on a form where email is optional and empty: nothing to
    // limit on. (The field is always PRESENT in a form submission — a request
    // without it at all would be a hand-crafted one.)
    glsr(OptionManager::class)->set('settings.forms.limit', 'email');
    // An earlier visitor also left the email blank. A blank value is not an identity, so that
    // review does not count against this one.
    \GeminiLabs\SiteReviews\Tests\createReview(['email' => '']);

    expect((new ReviewLimitsValidator(new Request(['email' => ''])))->validate()->isValid())->toBeTrue();
});

test('the akismet request body drops what akismet cannot read', function () {
    // buildUrlQuery: booleans become 0/1, arrays and blanks are dropped entirely.
    $validator = new \GeminiLabs\SiteReviews\Modules\Validators\AkismetValidator(new Request([]));
    $query = \GeminiLabs\SiteReviews\Tests\protectedMethod(
        \GeminiLabs\SiteReviews\Modules\Validators\AkismetValidator::class, 'buildUrlQuery'
    )->invoke($validator, ['flag' => false, 'list' => ['a'], 'blank' => '', 'ok' => 'yes']);

    expect($query)->toContain('flag=0')
        ->and($query)->toContain('ok=yes')
        ->and($query)->not->toContain('list')
        ->and($query)->not->toContain('blank');
});

test('the honeypot hash verifies its own form and nobody else\'s', function () {
    $honeypot = glsr(\GeminiLabs\SiteReviews\Modules\Honeypot::class);
    $hash = $honeypot->hash('my-form');

    expect($honeypot->verify($hash, 'my-form'))->toBeTrue()
        ->and($honeypot->verify($hash, 'another-form'))->toBeFalse()
        ->and($honeypot->verify('forged', 'my-form'))->toBeFalse();
});

test('the assignment limits combine with AND even on a loose-assignment site', function () {
    // ReviewController answers the operator from reviews.assignment (loose = OR);
    // the validator's own filter, at a later priority, must force AND for the
    // limits query regardless — "already reviewed ANY of these" would over-block.
    glsr(OptionManager::class)->set('settings.reviews.assignment', 'loose');
    glsr(OptionManager::class)->set('settings.forms.limit', 'email');
    glsr(OptionManager::class)->set('settings.forms.limit_assignments', ['assigned_posts', 'assigned_terms']);
    $seen = new ArrayObject();
    add_filter('site-reviews/query/sql/clause/operator', function ($operator) use ($seen) {
        $seen->append($operator);
        return $operator;
    }, 30); // after the validator's own filter at 20

    (new ReviewLimitsValidator(new Request([
        'email' => 'operator@example.org',
        'assigned_posts' => [\GeminiLabs\SiteReviews\Tests\createPost()],
        'assigned_terms' => [\GeminiLabs\SiteReviews\Tests\createTerm(['taxonomy' => glsr()->taxonomy])],
    ])))->validate();

    expect($seen->getArrayCopy())->toContain('AND');
});

/*
 * A forged proxy header against the controls that are keyed on the IP address.
 *
 * The site selected X-Forwarded-For and trusts the proxy at 10.0.0.1. A visitor at 203.0.113.9
 * sends a different address in the header with each review. Up to 8.3.4 the header was believed
 * from any sender and read from the left, so each review had a new address and neither the per-IP
 * limit nor the IP blacklist saw the visitor.
 */

/**
 * One review from $peer, the address that connected to the web server, with $header as the
 * X-Forwarded-For header. The other fields are new each time, so only the IP address repeats.
 */
function submitWithProxyHeader($test, string $peer, string $header): object
{
    update_option(glsr()->prefix.'ip_proxy', [
        'proxy_http_header' => 'x-forwarded-for',
        'trusted_proxies' => '10.0.0.1',
    ]);
    $original = $_SERVER;
    $_SERVER['REMOTE_ADDR'] = $peer;
    $_SERVER['HTTP_X_FORWARDED_FOR'] = $header;
    try {
        return (fn () => $this->performAjaxRequest($this->request([
            'content' => $this->faker->sentence(12),
            'email' => $this->faker->email(),
            'name' => $this->faker->name(),
            'rating' => 5,
            'terms' => 1,
            'title' => $this->faker->sentence(4),
        ])))->call($test);
    } finally {
        $_SERVER = $original;
    }
}

test('a forged proxy header does not get a visitor past the per-ip review limit', function () {
    add_filter('site-reviews/validators', fn () => [
        ReviewLimitsValidator::class,
    ]);
    glsr(OptionManager::class)->set('settings.forms.limit', 'ip_address');

    // The visitor connects to the web server directly, which is not a trusted proxy.
    $first = submitWithProxyHeader($this, '203.0.113.9', '198.51.100.1');
    $second = submitWithProxyHeader($this, '203.0.113.9', '198.51.100.2');

    expect($first->success)->toBeTrue()
        ->and(glsr_get_review($first->data->review->ID)->ip_address)->toBe('203.0.113.9')
        ->and($second->success)->toBeFalse()
        ->and($second->data->message)->toEqual($this->messageFailedReviewLimits);
});

test('a forged first entry does not get a visitor past the per-ip review limit through a trusted proxy', function () {
    add_filter('site-reviews/validators', fn () => [
        ReviewLimitsValidator::class,
    ]);
    glsr(OptionManager::class)->set('settings.forms.limit', 'ip_address');

    // The proxy adds the visitor to the end of the header and keeps what the visitor sent.
    $first = submitWithProxyHeader($this, '10.0.0.1', '198.51.100.1, 203.0.113.9');
    $second = submitWithProxyHeader($this, '10.0.0.1', '198.51.100.2, 203.0.113.9');

    expect($first->success)->toBeTrue()
        ->and(glsr_get_review($first->data->review->ID)->ip_address)->toBe('203.0.113.9')
        ->and($second->success)->toBeFalse()
        ->and($second->data->message)->toEqual($this->messageFailedReviewLimits);
});

test('a forged proxy header does not get a blacklisted visitor past the ip blacklist', function () {
    add_filter('site-reviews/validators', fn () => [
        BlacklistValidator::class,
    ]);
    glsr(OptionManager::class)->set('settings.forms.blacklist.action', 'reject');
    glsr(OptionManager::class)->set('settings.forms.blacklist.entries', '203.0.113.9');
    glsr(OptionManager::class)->set('settings.forms.blacklist.integration', '');

    $response = submitWithProxyHeader($this, '203.0.113.9', '198.51.100.1');

    expect($response->success)->toBeFalse()
        ->and($response->data->message)->toEqual($this->messageFailedBlacklist);
});

/*
 * The length a visitor may type: 250 characters in a text field and 10,000 in a textarea.
 */

test('the review form allows 250 characters in a text field and 10,000 in the review', function () {
    $form = do_shortcode('[site_reviews_form]');
    expect($form)->toMatch('~<input[^>]*name="site-reviews&#091;title&#093;"[^>]*maxlength="250"~')
        ->and($form)->toMatch('~<input[^>]*name="site-reviews&#091;name&#093;"[^>]*maxlength="250"~')
        ->and($form)->toMatch('~<input[^>]*name="site-reviews&#091;email&#093;"[^>]*maxlength="100"~')
        ->and($form)->toMatch('~<textarea[^>]*name="site-reviews&#091;content&#093;"[^>]*maxlength="10000"~');

    $refused = $this->submitValues(['content' => str_repeat('x', 10001), 'title' => str_repeat('t', 251)]);
    expect($refused->success)->toBeFalse()
        ->and($refused->data->errors->content[0])->toBe('This field is too long.')
        ->and($refused->data->errors->title[0])->toBe('This field is too long.');
    expect($this->submitValues(['content' => str_repeat('x', 10000), 'title' => str_repeat('t', 250)])->success)->toBeTrue();
});

test('the name, email and url of a review are limited to their columns', function () {
    expect($this->submitValues(['name' => str_repeat('n', 251)])->data->errors->name[0])->toBe('This field is too long.')
        ->and($this->submitValues(['email' => str_repeat('e', 90).'@example.org'])->data->errors->email[0])->toBe('This field is too long.')
        ->and($this->submitValues(['name' => str_repeat('n', 250)])->success)->toBeTrue();
});

test('a custom field is limited by its type, in the form and in the submission', function () {
    add_filter('site-reviews/config/forms/review-form', fn (array $config) => $config + [
        'opinion' => ['label' => 'Opinion', 'type' => 'textarea'],
        'website' => ['label' => 'Website', 'type' => 'url'],
        'work_email' => ['label' => 'Work email', 'type' => 'email'],
    ]);
    $form = do_shortcode('[site_reviews_form]');
    expect($form)->toMatch('~<textarea[^>]*name="site-reviews&#091;opinion&#093;"[^>]*maxlength="10000"~')
        ->and($form)->toMatch('~<input[^>]*name="site-reviews&#091;website&#093;"[^>]*maxlength="250"~')
        ->and($form)->toMatch('~<input[^>]*name="site-reviews&#091;work_email&#093;"[^>]*maxlength="100"~');

    $accepted = $this->submitValues(['opinion' => str_repeat('o', 10000), 'website' => 'https://example.org/'.str_repeat('w', 230)]);
    expect($accepted->success)->toBeTrue()
        ->and(mb_strlen(glsr_get_review($accepted->data->review->ID)->custom()->opinion))->toBe(10000);

    $refused = $this->submitValues(['email' => 'second@example.org', 'opinion' => str_repeat('o', 10001), 'website' => 'https://example.org/'.str_repeat('w', 231), 'work_email' => str_repeat('e', 90).'@example.org']);
    expect($refused->data->errors->opinion[0])->toBe('This field is too long.')
        ->and($refused->data->errors->website[0])->toBe('This field is too long.')
        ->and($refused->data->errors->work_email[0])->toBe('This field is too long.');
});

test('a field the form hides is still limited when it is posted anyway', function () {
    // excluded is what the form prints for its hidden fields; a visitor can post one of their own
    $refused = $this->submitValues(['excluded' => 'title', 'title' => str_repeat('t', 251)]);

    expect($refused->success)->toBeFalse()
        ->and($refused->data->errors->title[0])->toBe('This field is too long.');
});

test('a value the form has no field for is not saved as a custom field', function () {
    $accepted = $this->submitValues(['_junk' => 'underscored', 'junk' => 'plain', 'custom_more' => 'more']);

    expect($accepted->success)->toBeTrue();
    $review = glsr_get_review($accepted->data->review->ID);
    expect($review->custom()->toArray())->toBe([])
        ->and(get_post_meta($review->ID, '_custom_junk', true))->toBe('')
        ->and(get_post_meta($review->ID, '_custom__junk', true))->toBe('')
        ->and(get_post_meta($review->ID, '_custom_more', true))->toBe('');
});

test('a list is allowed only where the field takes one, with at most one item per option', function () {
    add_filter('site-reviews/config/forms/review-form', fn (array $config) => $config + [
        'topics' => ['label' => 'Topics', 'options' => ['price' => 'Price', 'service' => 'Service', 'staff' => 'Staff'], 'type' => 'checkbox'],
    ]);

    $accepted = $this->submitValues(['topics' => ['price', 'staff']]);
    expect($accepted->success)->toBeTrue()
        ->and(glsr_get_review($accepted->data->review->ID)->custom()->topics)->toBe('price, staff'); // a custom field is stored as text

    expect($this->submitValues(['email' => 'two@example.org', 'topics' => ['a', 'b', 'c', 'd']])->data->errors->topics[0])->toBe('Maximum value for this field is 3.')
        ->and($this->submitValues(['email' => 'three@example.org', 'topics' => [str_repeat('x', 251)]])->data->errors->topics[0])->toBe('This field is too long.')
        ->and($this->submitValues(['email' => 'four@example.org', 'title' => ['a', 'b']])->data->errors->title[0])->toBe('This field is too long.');
});

test('a text field holding a JSON list is measured as text', function () {
    $json = wp_json_encode(array_fill(0, 100, str_repeat('x', 20))); // 2,300 characters, 100 items

    expect($this->submitValues(['title' => $json])->data->errors->title[0])->toBe('This field is too long.');
});

test('a field of a type that core has no element for is left to the feature that adds it', function () {
    add_filter('site-reviews/config/forms/review-form', fn (array $config) => $config + [
        'attachments' => ['label' => 'Attachments', 'type' => 'images'],
    ]);

    expect($this->submitValues(['attachments' => str_repeat('1,', 600)])->success)->toBeTrue();
});

test('a review created in code or over the REST API is held to the form\'s limits, and one created in code keeps every custom field', function () {
    wp_set_current_user(GeminiLabs\SiteReviews\Tests\createUser(['role' => 'administrator']));
    $content = str_repeat('word ', 2000); // 10,000 characters
    $tooLong = str_repeat('word ', 2400);

    $review = glsr_create_review(['content' => $content, 'email' => 'code@example.org', 'junk' => 'kept', 'name' => 'Code', 'rating' => 4, 'title' => 'Long']);
    $refused = glsr_create_review(['content' => $tooLong, 'email' => 'long@example.org', 'name' => 'Code', 'rating' => 4, 'title' => 'Too long']);
    $created = GeminiLabs\SiteReviews\Tests\restRequest('POST', '/site-reviews/v1/reviews', ['content' => $content, 'email' => 'rest@example.org', 'name' => 'Rest', 'rating' => 4, 'title' => 'Long too']);
    $refusedRest = GeminiLabs\SiteReviews\Tests\restRequest('POST', '/site-reviews/v1/reviews', ['content' => $tooLong, 'email' => 'rest2@example.org', 'name' => 'Rest', 'rating' => 4, 'title' => 'Too long too']);

    expect(mb_strlen($review->content))->toBe(9999) // trimmed
        ->and($review->custom()->junk)->toBe('kept')
        ->and($refused)->toBeFalse()
        ->and($created->get_status())->toBe(201)
        ->and(mb_strlen(glsr_get_review($created->get_data()['id'])->content))->toBe(9999)
        ->and($refusedRest->get_status())->toBe(400);
});

test('the form limit counts a line break once, keeps a lower rule of the field and leaves a number alone', function () {
    $lines = implode("\r\n", array_fill(0, 10, str_repeat('x', 999))); // 9,999 characters as the browser counts them
    expect($this->submitValues(['content' => $lines, 'title' => 'Line breaks'])->success)->toBeTrue();

    $lower = fn (array $config) => array_replace_recursive($config, ['title' => ['validation' => 'max:100']]);
    add_filter('site-reviews/review-form/config', $lower);
    $refused = $this->submitValues(['content' => 'The content of a review with a long title.', 'email' => 'two@example.org', 'title' => str_repeat('t', 150)]);
    remove_filter('site-reviews/review-form/config', $lower);
    expect($refused->success)->toBeFalse()
        ->and($refused->data->errors->title[0])->toBe('This field allows a maximum of 100 characters.');

    $number = fn (array $config) => array_replace_recursive($config, ['title' => ['validation' => 'number']]);
    add_filter('site-reviews/review-form/config', $number);
    $accepted = $this->submitValues(['content' => 'The content of a review with a number for a title.', 'email' => 'three@example.org', 'title' => '12345678']);
    remove_filter('site-reviews/review-form/config', $number);
    expect($accepted->success)->toBeTrue();
});

test('a review created in code inside another, or after one that failed, is created', function () {
    $long = fn (string $email) => ['content' => str_repeat('word ', 2000), 'email' => $email, 'name' => 'Code', 'rating' => 4, 'title' => 'Long'];
    $inner = function () use (&$inner) {
        remove_action('site-reviews/review/request', $inner);
        glsr_create_review(['content' => 'Created while another review is.', 'email' => 'inner@example.org', 'name' => 'Inner', 'rating' => 5, 'title' => 'Inner']);
    };
    add_action('site-reviews/review/request', $inner);
    expect(glsr_create_review($long('outer@example.org')))->not->toBeFalse();

    $thrower = function () use (&$thrower) {
        remove_action('site-reviews/review/request', $thrower);
        throw new RuntimeException('stopped');
    };
    add_action('site-reviews/review/request', $thrower);
    expect(fn () => glsr_create_review($long('thrower@example.org')))->toThrow(RuntimeException::class);
    expect(glsr_create_review($long('after@example.org')))->not->toBeFalse();
});
