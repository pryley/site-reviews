<?php

use GeminiLabs\SiteReviews\Contracts\FieldContract;
use GeminiLabs\SiteReviews\Modules\Html\SettingField;

uses()->group('plugin');

test('build general delete data on uninstall', function () {
    expect(buildSetting('settings.general.delete_data_on_uninstall'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.delete_data_on_uninstall">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-delete_data_on_uninstall">Delete data on uninstall</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-general-delete_data_on_uninstall" data-glsr-track="" name="site_reviews[settings][general][delete_data_on_uninstall]">'.
                    '<option value="">Do not delete anything</option>'.
                    '<option value="minimal">Delete all plugin settings, widgets settings, and caches</option>'.
                    '<option value="all">Delete everything (including all reviews and categories)</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build general style', function () {
    expect(buildSetting('settings.general.style'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.style">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-style">Plugin Style</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-general-style" name="site_reviews[settings][general][style]">'.
                    '<optgroup label="Styles">'.
                        '<option value="default">Site Reviews (default)</option>'.
                        '<option value="minimal">Site Reviews (minimal)</option>'.
                    '</optgroup>'.
                    '<optgroup label="Plugins">'.
                        '<option value="breakdance">Breakdance (v2)</option>'.
                        '<option value="contact_form_7">Contact Form 7 (v5)</option>'.
                        '<option value="elementor">Elementor Pro (v3)</option>'.
                        '<option value="ninja_forms">Ninja Forms (v3)</option>'.
                        '<option value="wpforms">WPForms (v1)</option>'.
                    '</optgroup>'.
                    '<optgroup label="Themes">'.
                        '<option value="bootstrap">Bootstrap (v5)</option>'.
                        '<option value="divi">Divi (v5)</option>'.
                        '<option value="twentyfifteen">Twenty Fifteen</option>'.
                        '<option value="twentysixteen">Twenty Sixteen</option>'.
                        '<option value="twentyseventeen">Twenty Seventeen</option>'.
                        '<option value="twentynineteen">Twenty Nineteen</option>'.
                        '<option value="twentytwenty">Twenty Twenty</option>'.
                        '<option value="twentytwentyone">Twenty Twenty-One</option>'.
                        '<option value="twentytwentytwo">Twenty Twenty-Two</option>'.
                    '</optgroup>'.
                '</select>'.
                '<p class="description">Description</p>'.
            '</td>'.
        '</tr>');
});

test('build general request verification', function () {
    expect(buildSetting('settings.general.request_verification'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.request_verification">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Request Verification</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Request Verification</span>'.
                    '</legend>'.
                    '<div class="inline regular-text">'.
                        '<label for="site_reviews-settings-general-request_verification-1">'.
                            '<input type="radio" id="site_reviews-settings-general-request_verification-1" name="site_reviews[settings][general][request_verification]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-request_verification-2">'.
                            '<input type="radio" id="site_reviews-settings-general-request_verification-2" name="site_reviews[settings][general][request_verification]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build general request verification message', function () {
    expect(buildSetting('settings.general.request_verification_message'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.request_verification_message">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-request_verification_message">'.
                        'Verification Template'.
                    '</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<div class="glsr-text-control">'.
                    '<textarea '.
                        'class="glsr-setting-field__autosize large-text" '.
                        'id="site_reviews-settings-general-request_verification_message" '.
                        'style="min-height:3lh;" '.
                        'name="site_reviews[settings][general][request_verification_message]" '.
                        'rows="3"'.
                    '></textarea>'.
                    '<div class="glsr-text-control__toolbar">'.
                        '<select class="hide-if-no-js" aria-label="Insert a tag">'.
                            '<option value="">Insert a tag</option>'.
                            '<option value="review_assigned_links">review_assigned_links</option>'.
                            '<option value="review_assigned_posts">review_assigned_posts</option>'.
                            '<option value="review_assigned_users">review_assigned_users</option>'.
                            '<option value="review_author">review_author</option>'.
                            '<option value="review_categories">review_categories</option>'.
                            '<option value="review_content">review_content</option>'.
                            '<option value="review_email">review_email</option>'.
                            '<option value="review_rating">review_rating</option>'.
                            '<option value="review_stars">review_stars</option>'.
                            '<option value="review_title">review_title</option>'.
                            '<option value="site_title">site_title</option>'.
                            '<option value="site_url">site_url</option>'.
                            '<option value="verify_url">verify_url</option>'.
                        '</select>'.
                        '<button '.
                            'class="button glsr-text-control__test dashicons dashicons-email hide-if-no-js" '.
                            'aria-label="Send a test email" '.
                            'data-email="verification" '.
                            'data-tooltip="site_reviews-settings-general-request_verification_message-test-tooltip" '.
                            'type="button"'.
                        '></button>'.
                        '<span class="glsr-tooltip" id="site_reviews-settings-general-request_verification_message-test-tooltip" popover="manual" role="tooltip">Send a test email</span>'.
                        '<button '.
                            'class="button glsr-text-control__reset dashicons dashicons-undo hide-if-no-js" '.
                            'aria-label="Reset value to default" '.
                            'data-default="Howdy,You recently submitted a review on &lt;a href=&quot;{site_url}&quot;&gt;{site_title}&lt;/a&gt;.To verify your review, please click the link below. If you believe this is an error, ignore this message and nothing more will happen.&lt;a href=&quot;{verify_url}&quot;&gt;Verify Review&lt;/a&gt;" '.
                            'data-tooltip="site_reviews-settings-general-request_verification_message-reset-tooltip" '.
                            'type="button"'.
                        '></button>'.
                        '<span class="glsr-tooltip" id="site_reviews-settings-general-request_verification_message-reset-tooltip" popover="manual" role="tooltip">Reset value to default</span>'.
                    '</div>'.
                '</div>'.
            '</td>'.
        '</tr>');
});

test('build general require approval', function () {
    expect(buildSetting('settings.general.require.approval'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.require.approval">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>'.
                        'Require Approval'.
                    '</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Require Approval</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-general-require-approval-1">'.
                            '<input type="radio" id="site_reviews-settings-general-require-approval-1" name="site_reviews[settings][general][require][approval]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-require-approval-2">'.
                            '<input type="radio" id="site_reviews-settings-general-require-approval-2" name="site_reviews[settings][general][require][approval]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build general require approval for', function () {
    expect(buildSetting('settings.general.require.approval_for'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.require.approval_for">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-require-approval_for">'.
                        'Require Approval For'.
                    '</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select '.
                    'class="regular-text" '.
                    'id="site_reviews-settings-general-require-approval_for" '.
                    'name="site_reviews[settings][general][require][approval_for]"'.
                '>'.
                    '<option value="5">5 stars or less</option>'.
                    '<option value="4">4 stars or less</option>'.
                    '<option value="3">3 stars or less</option>'.
                    '<option value="2">2 stars or less</option>'.
                    '<option value="1">1 star or less</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build general require login', function () {
    expect(buildSetting('settings.general.require.login'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.require.login">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Require Login</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Require Login</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-general-require-login-1">'.
                            '<input type="radio" id="site_reviews-settings-general-require-login-1" name="site_reviews[settings][general][require][login]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-require-login-2">'.
                            '<input type="radio" id="site_reviews-settings-general-require-login-2" name="site_reviews[settings][general][require][login]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build general require login url', function () {
    expect(buildSetting('settings.general.require.login_url'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.require.login_url">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-require-login_url">Custom Login URL</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input '.
                    'type="text" '.
                    'class="large-text" '.
                    'id="site_reviews-settings-general-require-login_url" '.
                    'name="site_reviews[settings][general][require][login_url]" '.
                    'placeholder="Placeholder" '.
                    'value="" '.
                '/>'.
            '</td>'.
        '</tr>');
});

test('build general require register', function () {
    expect(buildSetting('settings.general.require.register'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.require.register">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Show Registration Link</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Show Registration Link</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-general-require-register-1">'.
                            '<input type="radio" id="site_reviews-settings-general-require-register-1" name="site_reviews[settings][general][require][register]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-require-register-2">'.
                            '<input type="radio" id="site_reviews-settings-general-require-register-2" name="site_reviews[settings][general][require][register]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build general require register url', function () {
    expect(buildSetting('settings.general.require.register_url'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.require.register_url">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-require-register_url">Custom Registration URL</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input '.
                    'type="text" '.
                    'class="large-text" '.
                    'id="site_reviews-settings-general-require-register_url" '.
                    'name="site_reviews[settings][general][require][register_url]" '.
                    'placeholder="Placeholder" '.
                    'value="" '.
                '/>'.
            '</td>'.
        '</tr>');
});

test('build general multilingual', function () {
    expect(buildSetting('settings.general.multilingual'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.multilingual">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-multilingual">Multilingual</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-general-multilingual" name="site_reviews[settings][general][multilingual]">'.
                    '<option value="">No Integration</option>'.
                    '<option value="polylang">Integrate with Polylang</option>'.
                    '<option value="wpml">Integrate with WPML</option>'.
                '</select>'.
                '<p class="description">Description</p>'.
            '</td>'.
        '</tr>');
});

test('build general notifications', function () {
    expect(buildSetting('settings.general.notifications'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.notifications">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Notifications</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Notifications</span>'.
                    '</legend>'.
                    '<div>'.
                        '<label for="site_reviews-settings-general-notifications-1">'.
                            // the admin email is whatever the install was set up with
                            '<input type="checkbox" id="site_reviews-settings-general-notifications-1" name="site_reviews[settings][general][notifications][]" value="admin" /> Send to administrator <code>'.get_option('admin_email').'</code>'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-notifications-2">'.
                            '<input type="checkbox" id="site_reviews-settings-general-notifications-2" name="site_reviews[settings][general][notifications][]" value="author" /> Send to author of the page that the review is assigned to'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-notifications-3">'.
                            '<input type="checkbox" id="site_reviews-settings-general-notifications-3" name="site_reviews[settings][general][notifications][]" value="custom" /> Send to one or more email addresses'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-notifications-4">'.
                            '<input type="checkbox" id="site_reviews-settings-general-notifications-4" name="site_reviews[settings][general][notifications][]" value="discord" /> Send to <a href="https://discord.com/" target="_blank">Discord</a> channel'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-general-notifications-5">'.
                            '<input type="checkbox" id="site_reviews-settings-general-notifications-5" name="site_reviews[settings][general][notifications][]" value="slack" /> Send to <a href="https://slack.com/" target="_blank">Slack</a>'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build general notification discord', function () {
    expect(buildSetting('settings.general.notification_discord'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.notification_discord">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-notification_discord">'.
                        'Discord Webhook URL'.
                    '</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input '.
                    'type="text" '.
                    'class="large-text" '.
                    'id="site_reviews-settings-general-notification_discord" '.
                    'spellcheck="false" '.
                    'name="site_reviews[settings][general][notification_discord]" '.
                    'autocomplete="off" '.
                    'value="" />'.
            '</td>'.
        '</tr>');
});

test('build general notification slack', function () {
    expect(buildSetting('settings.general.notification_slack'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.notification_slack">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-notification_slack">'.
                        'Slack Webhook URL'.
                    '</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input '.
                    'type="text" '.
                    'class="large-text" '.
                    'id="site_reviews-settings-general-notification_slack" '.
                    'spellcheck="false" '.
                    'name="site_reviews[settings][general][notification_slack]" '.
                    'autocomplete="off" '.
                    'value="" />'.
            '</td>'.
        '</tr>');
});

test('build general notification from', function () {
    expect(buildSetting('settings.general.notification_from'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.notification_from">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-notification_from">Send Emails From</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input '.
                    'type="text" '.
                    'class="regular-text" '.
                    'id="site_reviews-settings-general-notification_from" '.
                    'name="site_reviews[settings][general][notification_from]" '.
                    'placeholder="Placeholder" '.
                    'value="" '.
                '/>'.
            '</td>'.
        '</tr>');
});

test('the notification from setting always shows', function () {
    // the verification email uses this address too
    expect(glsr()->settings('settings.general.notification_from'))->toHaveKey('label')->not->toHaveKey('depends_on');
});

test('build general notification email', function () {
    expect(buildSetting('settings.general.notification_email'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.notification_email">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-notification_email">Send Emails To</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input '.
                    'type="text" '.
                    'class="regular-text" '.
                    'id="site_reviews-settings-general-notification_email" '.
                    'name="site_reviews[settings][general][notification_email]" '.
                    'placeholder="Placeholder" '.
                    'value="" />'.
            '</td>'.
        '</tr>');
});

test('build general notification message', function () {
    expect(buildSetting('settings.general.notification_message'))->toEqual('<tr class="glsr-setting-field" data-field="settings.general.notification_message">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-general-notification_message">'.
                        'Notification Template'.
                    '</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<div class="glsr-text-control">'.
                    '<textarea '.
                        'class="glsr-setting-field__autosize large-text" '.
                        'id="site_reviews-settings-general-notification_message" '.
                        'style="min-height:3lh;" '.
                        'name="site_reviews[settings][general][notification_message]" '.
                        'rows="3">'.
                    '</textarea>'.
                    '<div class="glsr-text-control__toolbar">'.
                        '<select class="hide-if-no-js" aria-label="Insert a tag">'.
                            '<option value="">Insert a tag</option>'.
                            '<option value="approve_url">approve_url</option>'.
                            '<option value="edit_url">edit_url</option>'.
                            '<option value="review_assigned_links">review_assigned_links</option>'.
                            '<option value="review_assigned_posts">review_assigned_posts</option>'.
                            '<option value="review_assigned_users">review_assigned_users</option>'.
                            '<option value="review_author">review_author</option>'.
                            '<option value="review_categories">review_categories</option>'.
                            '<option value="review_content">review_content</option>'.
                            '<option value="review_email">review_email</option>'.
                            '<option value="review_id">review_id</option>'.
                            '<option value="review_ip">review_ip</option>'.
                            '<option value="review_rating">review_rating</option>'.
                            '<option value="review_stars">review_stars</option>'.
                            '<option value="review_title">review_title</option>'.
                            '<option value="site_title">site_title</option>'.
                            '<option value="site_url">site_url</option>'.
                        '</select>'.
                        '<button '.
                            'class="button glsr-text-control__test dashicons dashicons-email hide-if-no-js" '.
                            'aria-label="Send a test email" '.
                            'data-email="notification" '.
                            'data-tooltip="site_reviews-settings-general-notification_message-test-tooltip" '.
                            'type="button"'.
                        '></button>'.
                        '<span class="glsr-tooltip" id="site_reviews-settings-general-notification_message-test-tooltip" popover="manual" role="tooltip">Send a test email</span>'.
                        '<button '.
                            'class="button glsr-text-control__reset dashicons dashicons-undo hide-if-no-js" '.
                            'aria-label="Reset value to default" '.
                            'data-default="&lt;strong&gt;A new {review_rating}-star review has been submitted:&lt;/strong&gt;{review_title}{review_content}{review_author} ({review_email}) - {review_ip}&lt;a href=&quot;{edit_url}&quot;&gt;Edit Review&lt;/a&gt;" '.
                            'data-tooltip="site_reviews-settings-general-notification_message-reset-tooltip" '.
                            'type="button"'.
                        '></button>'.
                        '<span class="glsr-tooltip" id="site_reviews-settings-general-notification_message-reset-tooltip" popover="manual" role="tooltip">Reset value to default</span>'.
                    '</div>'.
                '</div>'.
            '</td>'.
        '</tr>');
});

test('build reviews date format', function () {
    expect(buildSetting('settings.reviews.date.format'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.date.format">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-date-format">Date Format</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-reviews-date-format" name="site_reviews[settings][reviews][date][format]">'.
                    '<option value="">Use the default date format</option>'.
                    '<option value="relative">Use a relative date format</option>'.
                    '<option value="custom">Use a custom date format</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build reviews date custom', function () {
    expect(buildSetting('settings.reviews.date.custom'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.date.custom">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-date-custom">Custom Date Format</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<div class="glsr-text-control regular-text">'.
                    '<input type="text" class="regular-text" id="site_reviews-settings-reviews-date-custom" name="site_reviews[settings][reviews][date][custom]" value="" />'.
                    '<button '.
                        'class="button glsr-text-control__reset dashicons dashicons-undo hide-if-no-js" '.
                        'aria-label="Reset value to default" '.
                        'data-default="'.esc_attr(get_option('date_format')).'" '.
                        'data-tooltip="site_reviews-settings-reviews-date-custom-reset-tooltip" '.
                        'type="button"'.
                    '></button>'.
                    '<span class="glsr-tooltip" id="site_reviews-settings-reviews-date-custom-reset-tooltip" popover="manual" role="tooltip">Reset value to default</span>'.
                '</div>'.
            '</td>'.
        '</tr>');
});

test('build reviews name format', function () {
    expect(buildSetting('settings.reviews.name.format'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.name.format">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-name-format">Name Format</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-reviews-name-format" name="site_reviews[settings][reviews][name][format]">'.
                    '<option value="">Use the name as given</option>'.
                    '<option value="first">Use the first name only</option>'.
                    '<option value="first_initial">Convert first name to an initial</option>'.
                    '<option value="last_initial">Convert last name to an initial</option>'.
                    '<option value="initials">Convert to all initials</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build reviews name initial', function () {
    expect(buildSetting('settings.reviews.name.initial'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.name.initial">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-name-initial">Initial Format</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-reviews-name-initial" name="site_reviews[settings][reviews][name][initial]">'.
                    '<option value="">Initial with a space</option>'.
                    '<option value="period">Initial with a period</option>'.
                    '<option value="period_space">Initial with a period and a space</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build reviews assignment', function () {
    expect(buildSetting('settings.reviews.assignment'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.assignment">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-assignment">Review Assignment</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-reviews-assignment" name="site_reviews[settings][reviews][assignment]">'.
                    '<option value="loose">Loose Assignment (slower database queries)</option>'.
                    '<option value="strict">Strict Assignment (faster database queries)</option>'.
                '</select>'.
                '<p class="description hidden" data-value="loose">Display reviews assigned to this <code>OR</code> that.</p>'.
                '<p class="description hidden" data-value="strict">Display reviews assigned to this <code>AND</code> that.</p>'.
            '</td>'.
        '</tr>');
});

test('build a secret setting with a description for its saved value and for no value', function () {
    $html = buildSettingField([
        'description' => ['' => 'Enter your key.', 'abc' => 'This key works.'],
        'name' => 'settings.general.example',
        'type' => 'secret',
        'value' => 'abc',
    ]);
    expect($html)->toContain('</span>'.
        '<p class="description hidden" data-value="">Enter your key.</p>'.
        '<p class="description" data-value="abc">This key works.</p>'.
    '</td>');
});

test('build a secret setting that shows its value', function () {
    $args = ['name' => 'settings.general.example', 'type' => 'secret', 'value' => 'abc'];
    expect(buildSettingField($args))->toContain('<span class="wp-pwd"><input')
        ->and(buildSettingField($args + ['unmasked' => true]))->not->toContain('wp-pwd')
        ->and(buildSettingField($args + ['unmasked' => true]))->toContain('value="abc"')
        ->and(buildSettingField($args + ['unmasked' => true]))->not->toContain('unmasked');
});

test('build a text setting with a tag select and a reset button as an input under a toolbar', function () {
    $args = ['default' => 'Hello {site_title}', 'name' => 'settings.general.example', 'type' => 'text', 'value' => 'x'];
    $html = buildSettingField($args + ['tags' => ['site_title' => '', 'site_url' => '']]);
    expect($html)->toContain('<div class="glsr-text-control regular-text"><input type="text" class="regular-text" ')
        ->and($html)->toContain(' value="x" /><div class="glsr-text-control__toolbar">')
        ->and($html)->toContain('<option value="">Insert a tag</option><option value="site_title">site_title</option><option value="site_url">site_url</option></select>')
        ->and($html)->toContain('glsr-text-control__reset')
        ->and($html)->toContain('data-default="Hello {site_title}"')
        ->and($html)->not->toContain('glsr-text-control__test');
});

test('build a textarea setting of one row when its sanitizer is text', function (string $sanitizer, bool $singleLine) {
    $args = ['default' => 'Hello', 'name' => 'settings.general.example', 'rows' => 8, 'tags' => ['site_title' => ''], 'type' => 'textarea', 'value' => 'x'];
    $html = buildSettingField($args + array_filter(compact('sanitizer')));
    if ($singleLine) {
        expect($html)->toContain('<div class="glsr-text-control glsr-text-control--single-line"><textarea class="large-text" ')
            ->and($html)->toContain(' rows="1">x</textarea><div class="glsr-text-control__toolbar">')
            ->and($html)->not->toContain('sanitizer');
    } else {
        expect($html)->toContain('<div class="glsr-text-control"><textarea class="large-text" ')
            ->and($html)->toContain(' rows="8">x</textarea><div class="glsr-text-control__toolbar">')
            ->and($html)->not->toContain('sanitizer');
    }
})->with([
    'text' => ['text', true],
    'text-html' => ['text-html:a', false],
    'text-post' => ['text-post', false],
    'text:multiline' => ['text:multiline', false],
    'without a sanitizer' => ['', false],
]);

test('build a text setting with only a reset button as an input without a toolbar', function () {
    $args = ['default' => 'Y-m-d', 'name' => 'settings.general.example', 'type' => 'text', 'value' => 'x'];
    $html = buildSettingField($args);
    expect($html)->toContain('<div class="glsr-text-control regular-text"><input type="text" class="regular-text" ')
        ->and($html)->toContain(' value="x" /><button class="button glsr-text-control__reset ')
        ->and($html)->toContain('data-default="Y-m-d"')
        ->and($html)->not->toContain('glsr-text-control__toolbar')
        ->and(buildSettingField(['class' => 'large-text code'] + $args))
            ->toContain('<div class="glsr-text-control large-text"><input type="text" class="code large-text" ')
        ->and(buildSettingField(['default' => ''] + $args))->toContain('<td><input type="text" class="regular-text" ');
});

test('build a setting with a description for each option', function () {
    $html = buildSettingField([
        'description' => ['*' => 'About the setting.', 'a' => 'About A.', 'b' => '', 'c' => 'About <code>C</code>.<script>x</script>'],
        'name' => 'settings.general.example',
        'options' => ['a' => 'A', 'b' => 'B', 'c' => 'C'],
        'type' => 'select',
        'value' => 'c',
    ]);
    expect($html)->toContain('</select>'.
        '<p class="description">Description</p>'.
        '<p class="description hidden" data-value="a">About A.</p>'.
        '<p class="description" data-value="c">About <code>C</code>.</p>'.
    '</td>');
});

test('build reviews assigned links', function () {
    expect(buildSetting('settings.reviews.assigned_links'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.assigned_links">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Enable Assigned Links</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Enable Assigned Links</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-reviews-assigned_links-1">'.
                            '<input type="radio" id="site_reviews-settings-reviews-assigned_links-1" name="site_reviews[settings][reviews][assigned_links]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-reviews-assigned_links-2">'.
                            '<input type="radio" id="site_reviews-settings-reviews-assigned_links-2" name="site_reviews[settings][reviews][assigned_links]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build reviews avatars', function () {
    expect(buildSetting('settings.reviews.avatars'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.avatars">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Enable Avatars</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Enable Avatars</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-reviews-avatars-1">'.
                            '<input type="radio" id="site_reviews-settings-reviews-avatars-1" name="site_reviews[settings][reviews][avatars]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-reviews-avatars-2">'.
                            '<input type="radio" id="site_reviews-settings-reviews-avatars-2" name="site_reviews[settings][reviews][avatars]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build reviews avatars fallback', function () {
    expect(buildSetting('settings.reviews.avatars_fallback'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.avatars_fallback">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-avatars_fallback">Fallback Avatar</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-reviews-avatars_fallback" name="site_reviews[settings][reviews][avatars_fallback]">'.
                    '<option value="custom">Custom Image URL</option>'.
                    '<option value="identicon">Identicon (geometric patterns)</option>'.
                    '<option value="initials">Initials (initials of reviewer\'s name)</option>'.
                    '<option value="monsterid">Monster (monsters with generated faces)</option>'.
                    '<option value="mystery">Mystery (silhouetted outline of a person)</option>'.
                    '<option value="none">None (select this if you want an avatar plugin to manage the fallback avatar)</option>'.
                    '<option value="pixels">Pixel Avatars (locally generated)</option>'.
                    '<option value="retro">Retro (8-bit arcade-style pixelated faces)</option>'.
                    '<option value="robohash">Robohash (robots with generated faces)</option>'.
                    '<option value="wavatar">Wavatar (faces with generated features)</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build reviews avatars fallback url', function () {
    expect(buildSetting('settings.reviews.avatars_fallback_url'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.avatars_fallback_url">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-avatars_fallback_url">Fallback Avatar URL</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="large-text" id="site_reviews-settings-reviews-avatars_fallback_url" name="site_reviews[settings][reviews][avatars_fallback_url]" value="" />'.
            '</td>'.
        '</tr>');
});

test('build reviews avatars regenerate', function () {
    expect(buildSetting('settings.reviews.avatars_regenerate'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.avatars_regenerate">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Regenerate Avatars</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Regenerate Avatars</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-reviews-avatars_regenerate-1">'.
                            '<input type="radio" id="site_reviews-settings-reviews-avatars_regenerate-1" name="site_reviews[settings][reviews][avatars_regenerate]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-reviews-avatars_regenerate-2">'.
                            '<input type="radio" id="site_reviews-settings-reviews-avatars_regenerate-2" name="site_reviews[settings][reviews][avatars_regenerate]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build reviews avatars size', function () {
    expect(buildSetting('settings.reviews.avatars_size'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.avatars_size">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-avatars_size">Avatar Size</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="number" class="small-text" id="site_reviews-settings-reviews-avatars_size" name="site_reviews[settings][reviews][avatars_size]" min="16" value="" />&nbsp;pixels'.
            '</td>'.
        '</tr>');
});

test('build reviews excerpts', function () {
    expect(buildSetting('settings.reviews.excerpts'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.excerpts">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Enable Excerpts</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Enable Excerpts</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-reviews-excerpts-1">'.
                            '<input type="radio" id="site_reviews-settings-reviews-excerpts-1" name="site_reviews[settings][reviews][excerpts]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-reviews-excerpts-2">'.
                            '<input type="radio" id="site_reviews-settings-reviews-excerpts-2" name="site_reviews[settings][reviews][excerpts]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build reviews excerpts action', function () {
    expect(buildSetting('settings.reviews.excerpts_action'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.excerpts_action">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-excerpts_action">Excerpt Action</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-reviews-excerpts_action" name="site_reviews[settings][reviews][excerpts_action]">'.
                    '<option value="">Collapse/Expand the review</option>'.
                    '<option value="modal">Display the review in a modal</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build reviews excerpts length', function () {
    expect(buildSetting('settings.reviews.excerpts_length'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.excerpts_length">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-reviews-excerpts_length">Excerpt Length</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="number" class="small-text" id="site_reviews-settings-reviews-excerpts_length" name="site_reviews[settings][reviews][excerpts_length]" value="" />&nbsp;words'.
            '</td>'.
        '</tr>');
});

test('build reviews fallback', function () {
    expect(buildSetting('settings.reviews.fallback'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.fallback">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Enable Fallback Text</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Enable Fallback Text</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-reviews-fallback-1">'.
                            '<input type="radio" id="site_reviews-settings-reviews-fallback-1" name="site_reviews[settings][reviews][fallback]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-reviews-fallback-2">'.
                            '<input type="radio" id="site_reviews-settings-reviews-fallback-2" name="site_reviews[settings][reviews][fallback]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                    '<p class="description">Description</p>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build reviews pagination url parameter', function () {
    expect(buildSetting('settings.reviews.pagination.url_parameter'))->toEqual('<tr class="glsr-setting-field" data-field="settings.reviews.pagination.url_parameter">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Enable Paginated URLs</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Enable Paginated URLs</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-reviews-pagination-url_parameter-1">'.
                            '<input type="radio" id="site_reviews-settings-reviews-pagination-url_parameter-1" name="site_reviews[settings][reviews][pagination][url_parameter]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-reviews-pagination-url_parameter-2">'.
                            '<input type="radio" id="site_reviews-settings-reviews-pagination-url_parameter-2" name="site_reviews[settings][reviews][pagination][url_parameter]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                    '<p class="description">Description</p>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build schema integration plugin', function () {
    expect(buildSetting('settings.schema.integration.plugin'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.integration.plugin">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-integration-plugin">Integrate with plugin</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-schema-integration-plugin" name="site_reviews[settings][schema][integration][plugin]">'.
                    '<option value="">No Integration</option>'.
                    '<option value="rankmath">RankMath Pro</option>'.
                    '<option value="saswp">Schema & Structured Data for WP & AMP</option>'.
                    '<option value="schema_pro">Schema Pro</option>'.
                    '<option value="seopress">SEOPress Pro</option>'.
                    '<option value="yoast_seo">Yoast SEO</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build schema type default', function () {
    expect(buildSetting('settings.schema.type.default'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.type.default">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-type-default">Default Schema Type</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-schema-type-default" name="site_reviews[settings][schema][type][default]">'.
                    '<option value="LocalBusiness">Local Business</option>'.
                    '<option value="Product">Product</option>'.
                    '<option value="custom">Custom</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build schema type custom', function () {
    expect(buildSetting('settings.schema.type.custom'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.type.custom">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-type-custom">Custom Schema Type</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-type-custom" name="site_reviews[settings][schema][type][custom]" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema name default', function () {
    expect(buildSetting('settings.schema.name.default'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.name.default">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-name-default">Default Name</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-schema-name-default" name="site_reviews[settings][schema][name][default]">'.
                    '<option value="post">Use the current page title</option>'.
                    '<option value="custom">Enter a custom title</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build schema name custom', function () {
    expect(buildSetting('settings.schema.name.custom'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.name.custom">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-name-custom">Custom Name</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-name-custom" name="site_reviews[settings][schema][name][custom]" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema description default', function () {
    expect(buildSetting('settings.schema.description.default'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.description.default">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-description-default">Default Description</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-schema-description-default" name="site_reviews[settings][schema][description][default]">'.
                    '<option value="post">Use the current page excerpt</option>'.
                    '<option value="custom">Enter a custom description</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build schema description custom', function () {
    expect(buildSetting('settings.schema.description.custom'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.description.custom">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-description-custom">Custom Description</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-description-custom" name="site_reviews[settings][schema][description][custom]" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema url default', function () {
    expect(buildSetting('settings.schema.url.default'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.url.default">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-url-default">Default URL</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-schema-url-default" name="site_reviews[settings][schema][url][default]">'.
                    '<option value="post">Use the current page URL</option>'.
                    '<option value="custom">Enter a custom URL</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build schema url custom', function () {
    expect(buildSetting('settings.schema.url.custom'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.url.custom">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-url-custom">Custom URL</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-url-custom" name="site_reviews[settings][schema][url][custom]" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema image default', function () {
    expect(buildSetting('settings.schema.image.default'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.image.default">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-image-default">Default Image</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-schema-image-default" name="site_reviews[settings][schema][image][default]">'.
                    '<option value="post">Use the featured image of the current page</option>'.
                    '<option value="custom">Enter a custom image URL</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build schema image custom', function () {
    expect(buildSetting('settings.schema.image.custom'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.image.custom">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-image-custom">Custom Image URL</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-image-custom" name="site_reviews[settings][schema][image][custom]" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema address', function () {
    expect(buildSetting('settings.schema.address'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.address">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-address">Address</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-address" name="site_reviews[settings][schema][address]" placeholder="Placeholder" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema telephone', function () {
    expect(buildSetting('settings.schema.telephone'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.telephone">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-telephone">Telephone Number</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-telephone" name="site_reviews[settings][schema][telephone]" placeholder="Placeholder" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema pricerange', function () {
    expect(buildSetting('settings.schema.pricerange'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.pricerange">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-pricerange">Price Range</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-pricerange" name="site_reviews[settings][schema][pricerange]" placeholder="Placeholder" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema offertype', function () {
    expect(buildSetting('settings.schema.offertype'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.offertype">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-offertype">Offer Type</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-schema-offertype" name="site_reviews[settings][schema][offertype]">'.
                    '<option value="AggregateOffer">AggregateOffer</option>'.
                    '<option value="Offer">Offer</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build schema price', function () {
    expect(buildSetting('settings.schema.price'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.price">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-price">Price</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-price" name="site_reviews[settings][schema][price]" placeholder="Placeholder" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema lowprice', function () {
    expect(buildSetting('settings.schema.lowprice'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.lowprice">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-lowprice">Low Price</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-lowprice" name="site_reviews[settings][schema][lowprice]" placeholder="Placeholder" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema highprice', function () {
    expect(buildSetting('settings.schema.highprice'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.highprice">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-highprice">High Price</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-highprice" name="site_reviews[settings][schema][highprice]" placeholder="Placeholder" value="" />'.
            '</td>'.
        '</tr>');
});

test('build schema pricecurrency', function () {
    expect(buildSetting('settings.schema.pricecurrency'))->toEqual('<tr class="glsr-setting-field" data-field="settings.schema.pricecurrency">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-schema-pricecurrency">Price Currency</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-schema-pricecurrency" name="site_reviews[settings][schema][pricecurrency]" placeholder="Placeholder" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms required', function () {
    expect(buildSetting('settings.forms.required'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.required">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Required Fields</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Required Fields</span>'.
                    '</legend>'.
                    '<div>'.
                        '<label for="site_reviews-settings-forms-required-1">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-required-1" name="site_reviews[settings][forms][required][]" value="rating" /> Rating'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-required-2">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-required-2" name="site_reviews[settings][forms][required][]" value="title" /> Title'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-required-3">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-required-3" name="site_reviews[settings][forms][required][]" value="content" /> Review'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-required-4">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-required-4" name="site_reviews[settings][forms][required][]" value="name" /> Name'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-required-5">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-required-5" name="site_reviews[settings][forms][required][]" value="email" /> Email'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-required-6">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-required-6" name="site_reviews[settings][forms][required][]" value="terms" /> Terms'.
                        '</label>'.
                    '</div>'.
                    '<p class="description">Description</p>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build forms limit', function () {
    expect(buildSetting('settings.forms.limit'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.limit">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-limit">Limit Reviews</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-limit" name="site_reviews[settings][forms][limit]">'.
                    '<option value="">No Limit</option>'.
                    '<option value="email">By Email Address</option>'.
                    '<option value="ip_address">By IP Address</option>'.
                    '<option value="username">By Username (will only work for registered users)</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build forms limit time', function () {
    expect(buildSetting('settings.forms.limit_time'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.limit_time">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-limit_time">Limit Reviews For</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="number" class="small-text" id="site_reviews-settings-forms-limit_time" name="site_reviews[settings][forms][limit_time]" min="0" value="" />&nbsp;days'.
            '</td>'.
        '</tr>');
});

test('build forms limit assignments', function () {
    expect(buildSetting('settings.forms.limit_assignments'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.limit_assignments">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Restrict Limits To</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Restrict Limits To</span>'.
                    '</legend>'.
                    '<div>'.
                        '<label for="site_reviews-settings-forms-limit_assignments-1">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-limit_assignments-1" name="site_reviews[settings][forms][limit_assignments][]" value="assigned_posts" /> Assigned Posts'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-limit_assignments-2">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-limit_assignments-2" name="site_reviews[settings][forms][limit_assignments][]" value="assigned_terms" /> Assigned Terms'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-limit_assignments-3">'.
                            '<input type="checkbox" id="site_reviews-settings-forms-limit_assignments-3" name="site_reviews[settings][forms][limit_assignments][]" value="assigned_users" /> Assigned Users'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build forms limit whitelist email', function () {
    expect(buildSetting('settings.forms.limit_whitelist.email'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.limit_whitelist.email">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-limit_whitelist-email">Email Whitelist</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<textarea class="code glsr-setting-field__autosize large-text" id="site_reviews-settings-forms-limit_whitelist-email" style="min-height:3lh;" name="site_reviews[settings][forms][limit_whitelist][email]" rows="3"></textarea>'.
            '</td>'.
        '</tr>');
});

test('build forms limit whitelist ip address', function () {
    expect(buildSetting('settings.forms.limit_whitelist.ip_address'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.limit_whitelist.ip_address">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-limit_whitelist-ip_address">IP Address Whitelist</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<textarea class="code glsr-setting-field__autosize large-text" id="site_reviews-settings-forms-limit_whitelist-ip_address" style="min-height:3lh;" name="site_reviews[settings][forms][limit_whitelist][ip_address]" rows="3"></textarea>'.
            '</td>'.
        '</tr>');
});

test('build forms limit whitelist username', function () {
    expect(buildSetting('settings.forms.limit_whitelist.username'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.limit_whitelist.username">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-limit_whitelist-username">Username Whitelist</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<textarea class="code glsr-setting-field__autosize large-text" id="site_reviews-settings-forms-limit_whitelist-username" style="min-height:3lh;" name="site_reviews[settings][forms][limit_whitelist][username]" rows="3"></textarea>'.
            '</td>'.
        '</tr>');
});

test('build forms captcha integration', function () {
    expect(buildSetting('settings.forms.captcha.integration'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.captcha.integration">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-captcha-integration">CAPTCHA</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-captcha-integration" name="site_reviews[settings][forms][captcha][integration]">'.
                    '<option value="">Do not use</option>'.
                    '<option value="turnstile">Use Cloudflare Turnstile</option>'.
                    '<option value="friendlycaptcha">Use Friendly Captcha v1</option>'.
                    '<option value="friendlycaptcha_v2">Use Friendly Captcha v2</option>'.
                    '<option value="hcaptcha">Use hCaptcha</option>'.
                    '<option value="procaptcha">Use Prosopo Procaptcha</option>'.
                    '<option value="recaptcha_v2_invisible">Use reCAPTCHA v2 Invisible</option>'.
                    '<option value="recaptcha_v3">Use reCAPTCHA v3</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build forms friendlycaptcha key', function () {
    expect(buildSetting('settings.forms.friendlycaptcha.key'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.friendlycaptcha.key">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-friendlycaptcha-key">Site Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-friendlycaptcha-key" spellcheck="false" name="site_reviews[settings][forms][friendlycaptcha][key]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms friendlycaptcha secret', function () {
    expect(buildSetting('settings.forms.friendlycaptcha.secret'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.friendlycaptcha.secret">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-friendlycaptcha-secret">API Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-friendlycaptcha-secret" spellcheck="false" name="site_reviews[settings][forms][friendlycaptcha][secret]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms hcaptcha key', function () {
    expect(buildSetting('settings.forms.hcaptcha.key'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.hcaptcha.key">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-hcaptcha-key">Site Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-hcaptcha-key" spellcheck="false" name="site_reviews[settings][forms][hcaptcha][key]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms hcaptcha secret', function () {
    expect(buildSetting('settings.forms.hcaptcha.secret'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.hcaptcha.secret">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-hcaptcha-secret">Secret Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-hcaptcha-secret" spellcheck="false" name="site_reviews[settings][forms][hcaptcha][secret]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms procaptcha key', function () {
    expect(buildSetting('settings.forms.procaptcha.key'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.procaptcha.key">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-procaptcha-key">Site Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-procaptcha-key" spellcheck="false" name="site_reviews[settings][forms][procaptcha][key]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms procaptcha secret', function () {
    expect(buildSetting('settings.forms.procaptcha.secret'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.procaptcha.secret">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-procaptcha-secret">Secret Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-procaptcha-secret" spellcheck="false" name="site_reviews[settings][forms][procaptcha][secret]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms procaptcha type', function () {
    expect(buildSetting('settings.forms.procaptcha.type'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.procaptcha.type">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-procaptcha-type">CAPTCHA Type</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-procaptcha-type" name="site_reviews[settings][forms][procaptcha][type]">'.
                    '<option value="frictionless">Frictionless (invisible to the user)</option>'.
                    '<option value="image">Image Captcha (identify objects in images)</option>'.
                    '<option value="pow">Proof of Work (perform computational tasks)</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build forms recaptcha key', function () {
    expect(buildSetting('settings.forms.recaptcha.key'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.recaptcha.key">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-recaptcha-key">Site Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-recaptcha-key" spellcheck="false" name="site_reviews[settings][forms][recaptcha][key]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms recaptcha secret', function () {
    expect(buildSetting('settings.forms.recaptcha.secret'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.recaptcha.secret">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-recaptcha-secret">Secret Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-recaptcha-secret" spellcheck="false" name="site_reviews[settings][forms][recaptcha][secret]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms recaptcha v3 key', function () {
    expect(buildSetting('settings.forms.recaptcha_v3.key'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.recaptcha_v3.key">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-recaptcha_v3-key">Site Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-recaptcha_v3-key" spellcheck="false" name="site_reviews[settings][forms][recaptcha_v3][key]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms recaptcha v3 secret', function () {
    expect(buildSetting('settings.forms.recaptcha_v3.secret'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.recaptcha_v3.secret">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-recaptcha_v3-secret">Secret Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-recaptcha_v3-secret" spellcheck="false" name="site_reviews[settings][forms][recaptcha_v3][secret]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms recaptcha v3 threshold', function () {
    expect(buildSetting('settings.forms.recaptcha_v3.threshold'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.recaptcha_v3.threshold">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-recaptcha_v3-threshold">Score Threshold</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="number" class="small-text" id="site_reviews-settings-forms-recaptcha_v3-threshold" name="site_reviews[settings][forms][recaptcha_v3][threshold]" min="0" max="1" step="0.1" value="" />'.
                '<p class="description">Description</p>'.
            '</td>'.
        '</tr>');
});

test('build forms turnstile key', function () {
    expect(buildSetting('settings.forms.turnstile.key'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.turnstile.key">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-turnstile-key">Site Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-turnstile-key" spellcheck="false" name="site_reviews[settings][forms][turnstile][key]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms turnstile secret', function () {
    expect(buildSetting('settings.forms.turnstile.secret'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.turnstile.secret">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-turnstile-secret">Secret Key</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<input type="text" class="regular-text" id="site_reviews-settings-forms-turnstile-secret" spellcheck="false" name="site_reviews[settings][forms][turnstile][secret]" autocomplete="off" value="" />'.
            '</td>'.
        '</tr>');
});

test('build forms captcha badge', function () {
    expect(buildSetting('settings.forms.captcha.badge'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.captcha.badge">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-captcha-badge">CAPTCHA Placement</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-captcha-badge" name="site_reviews[settings][forms][captcha][badge]">'.
                    '<option value="above">Above Submit Button</option>'.
                    '<option value="below">Below Submit Button</option>'.
                    '<option value="bottomleft">Bottom Left</option>'.
                    '<option value="bottomright">Bottom Right</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build forms captcha theme', function () {
    expect(buildSetting('settings.forms.captcha.theme'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.captcha.theme">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-captcha-theme">CAPTCHA Theme</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-captcha-theme" name="site_reviews[settings][forms][captcha][theme]">'.
                    '<option value="light">Light</option>'.
                    '<option value="dark">Dark</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build forms captcha usage', function () {
    expect(buildSetting('settings.forms.captcha.usage'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.captcha.usage">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-captcha-usage">CAPTCHA Usage</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-captcha-usage" name="site_reviews[settings][forms][captcha][usage]">'.
                    '<option value="all">Use for everyone</option>'.
                    '<option value="guest">Use only for guest users</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build forms akismet', function () {
    expect(buildSetting('settings.forms.akismet'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.akismet">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Enable Akismet</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Enable Akismet</span>'.
                    '</legend>'.
                    '<div class="inline">'.
                        '<label for="site_reviews-settings-forms-akismet-1">'.
                            '<input type="radio" id="site_reviews-settings-forms-akismet-1" name="site_reviews[settings][forms][akismet]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-akismet-2">'.
                            '<input type="radio" id="site_reviews-settings-forms-akismet-2" name="site_reviews[settings][forms][akismet]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build forms prevent duplicates', function () {
    expect(buildSetting('settings.forms.prevent_duplicates'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.prevent_duplicates">'.
            '<th scope="row">'.
                '<div>'.
                    '<label>Prevent Duplicates</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<fieldset data-depends="">'.
                    '<legend class="screen-reader-text">'.
                        '<span>Prevent Duplicates</span>'.
                    '</legend>'.
                    '<div class="inline regular-text">'.
                        '<label for="site_reviews-settings-forms-prevent_duplicates-1">'.
                            '<input type="radio" id="site_reviews-settings-forms-prevent_duplicates-1" name="site_reviews[settings][forms][prevent_duplicates]" value="no" /> No'.
                        '</label>'.
                        '<br>'.
                        '<label for="site_reviews-settings-forms-prevent_duplicates-2">'.
                            '<input type="radio" id="site_reviews-settings-forms-prevent_duplicates-2" name="site_reviews[settings][forms][prevent_duplicates]" value="yes" /> Yes'.
                        '</label>'.
                    '</div>'.
                '</fieldset>'.
            '</td>'.
        '</tr>');
});

test('build forms blacklist integration', function () {
    expect(buildSetting('settings.forms.blacklist.integration'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.blacklist.integration">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-blacklist-integration">Blacklist</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-blacklist-integration" name="site_reviews[settings][forms][blacklist][integration]">'.
                    '<option value="">Use the Site Reviews Blacklist</option>'.
                    '<option value="comments">Use the WordPress Disallowed Comment Keys</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

test('build forms blacklist entries', function () {
    expect(buildSetting('settings.forms.blacklist.entries'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.blacklist.entries">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-blacklist-entries">Review Blacklist</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<textarea class="code glsr-setting-field__autosize large-text" id="site_reviews-settings-forms-blacklist-entries" style="min-height:3lh;" name="site_reviews[settings][forms][blacklist][entries]" rows="3"></textarea>'.
            '</td>'.
        '</tr>');
});

test('build forms blacklist action', function () {
    expect(buildSetting('settings.forms.blacklist.action'))->toEqual('<tr class="glsr-setting-field" data-field="settings.forms.blacklist.action">'.
            '<th scope="row">'.
                '<div>'.
                    '<label for="site_reviews-settings-forms-blacklist-action">Blacklist Action</label>'.
                '</div>'.
            '</th>'.
            '<td>'.
                '<select class="regular-text" id="site_reviews-settings-forms-blacklist-action" name="site_reviews[settings][forms][blacklist][action]">'.
                    '<option value="unapprove">Require approval</option>'.
                    '<option value="reject">Reject submission</option>'.
                '</select>'.
            '</td>'.
        '</tr>');
});

function buildSettingField(array $args = []): string
{
    $html = makeSettingField($args)->build();
    $parts = preg_split('/\R/', $html);
    $parts = array_map('trim', $parts);
    return implode('', $parts);
}

function buildSetting(string $name): string
{
    $args = glsr()->settings($name);
    $args = wp_parse_args($args, compact('name'));
    return buildSettingField($args);
}

function makeSettingField(array $args = []): FieldContract
{
    $field = new SettingField($args);
    if ($field->description) {
        $field->description = 'Description';
    }
    if ($field->placeholder) {
        $field->placeholder = 'Placeholder';
    }
    $field->tooltip = ''; // remove the tooltip as it's unecessary to test it.
    return $field;
}

test('build color falls back to its default when the setting has no value', function () {
    // The color element is used by the addons' settings; the picker must open on
    // the field's default rather than on black when nothing is saved yet.
    $html = buildSettingField(['name' => 'settings.fake.color', 'type' => 'color', 'default' => '#336699']);

    expect($html)->toContain('value="#336699"')
        ->and($html)->toContain('color-picker-hex')
        ->and($html)->toContain('type="text"'); // the picker mounts on a text input
});
