<?php

return [ // order is intentional
    'settings.general.delete_data_on_uninstall' => [
        'class' => 'regular-text',
        'data-glsr-track' => '',
        'default' => '',
        'options' => [
            '' => _x('Do not delete anything', 'admin-text', 'site-reviews'),
            'minimal' => _x('Delete all plugin settings, widgets settings, and caches', 'admin-text', 'site-reviews'),
            'all' => _x('Delete everything (including all reviews and categories)', 'admin-text', 'site-reviews'),
        ],
        'tooltip' => _x('Site Reviews will not delete anything when uninstalled unless you change this setting.', 'admin-text', 'site-reviews'),
        'label' => _x('Delete data on uninstall', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'type' => 'select',
    ],
    'settings.general.style' => [
        'class' => 'regular-text',
        'default' => 'default',
        'description' => _x('This will change the style of the review form to match popular themes and plugins.', 'admin-text', 'site-reviews'),
        'label' => _x('Plugin Style', 'admin-text', 'site-reviews'),
        'options' => [
            _x('Styles', 'admin-text', 'site-reviews') => [
                'default' => _x('Site Reviews (default)', 'admin-text', 'site-reviews'),
                'minimal' => _x('Site Reviews (minimal)', 'admin-text', 'site-reviews'),
            ],
            _x('Plugins', 'admin-text', 'site-reviews') => [
                'breakdance' => _x('Breakdance (v2)', 'admin-text', 'site-reviews'),
                'contact_form_7' => _x('Contact Form 7 (v5)', 'admin-text', 'site-reviews'),
                'elementor' => _x('Elementor Pro (v3)', 'admin-text', 'site-reviews'),
                'ninja_forms' => _x('Ninja Forms (v3)', 'admin-text', 'site-reviews'),
                'wpforms' => _x('WPForms (v1)', 'admin-text', 'site-reviews'),
            ],
            _x('Themes', 'admin-text', 'site-reviews') => [
                'bootstrap' => _x('Bootstrap (v5)', 'admin-text', 'site-reviews'),
                'divi' => _x('Divi (v5)', 'admin-text', 'site-reviews'),
                'twentyfifteen' => _x('Twenty Fifteen', 'admin-text', 'site-reviews'),
                'twentysixteen' => _x('Twenty Sixteen', 'admin-text', 'site-reviews'),
                'twentyseventeen' => _x('Twenty Seventeen', 'admin-text', 'site-reviews'),
                'twentynineteen' => _x('Twenty Nineteen', 'admin-text', 'site-reviews'),
                'twentytwenty' => _x('Twenty Twenty', 'admin-text', 'site-reviews'),
                'twentytwentyone' => _x('Twenty Twenty-One', 'admin-text', 'site-reviews'),
                'twentytwentytwo' => _x('Twenty Twenty-Two', 'admin-text', 'site-reviews'),
            ],
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Site Reviews relies on the CSS of your theme to style the review form. If your theme does not provide proper CSS rules for form elements and you are using a WordPress plugin/theme or CSS Framework listed here, please try selecting it, otherwise choose "Site Reviews (default)".', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.general.request_verification' => [
        'class' => 'regular-text',
        'default' => 'no',
        'label' => _x('Request Verification', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('This will send a verification email to the reviewer when a review is submitted.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.general.request_verification_message' => [
        'autosize' => true,
        'default' => glsr()->build('templates/verify-review'),
        'depends_on' => [
            'settings.general.request_verification' => ['yes'],
        ],
        'label' => _x('Verification Template', 'admin-text', 'site-reviews'),
        'rows' => 3,
        'sanitizer' => 'text-html:a',
        'tags' => glsr('Modules\Html\TemplateTags')->filteredTags([
            'exclude' => [
                'admin_email',
                'approve_url',
                'edit_url',
                'review_id',
                'review_ip',
                'review_link',
                'review_response',
                'review_type',
                'verified_date',
            ],
        ]),
        'test_email' => 'verification',
        'tooltip' => _x('The verification email sent to the reviewer when a review is submitted.', 'admin-text', 'site-reviews'),
        'type' => 'textarea',
    ],
    'settings.general.require.approval' => [
        'default' => 'no',
        'label' => _x('Require Approval', 'admin-text', 'site-reviews'),
        'tooltip' => _x('This will set the status of new review submissions to "unapproved".', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'type' => 'yes_no',
    ],
    'settings.general.require.approval_for' => [
        'class' => 'regular-text',
        'default' => 5,
        'depends_on' => [
            'settings.general.require.approval' => 'yes',
        ],
        'label' => _x('Require Approval For', 'admin-text', 'site-reviews'),
        'tooltip' => _x('The minimum rating that will change the status of a new review submission to "unapproved".', 'admin-text', 'site-reviews'),
        /* translators: %s is replaced with the rating number */
        'options' => glsr('Modules\Rating')->optionsArray(_n_noop('%s star or less', '%s stars or less', 'site-reviews')),
        'sanitizer' => 'rating',
        'type' => 'select',
    ],
    'settings.general.require.login' => [
        'default' => 'no',
        'label' => _x('Require Login', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('This will only allow registered users to submit reviews.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.general.require.login_url' => [
        'class' => 'large-text',
        'default' => '',
        'depends_on' => [
            'settings.general.require.login' => 'yes',
        ],
        'label' => _x('Custom Login URL', 'admin-text', 'site-reviews'),
        'placeholder' => wp_login_url(),
        'sanitizer' => 'url',
        /* translators: %s is replaced with a link to the "wp_login_url" function documentation */
        'tooltip' => sprintf(_x('Site Reviews uses the %s function to get the login URL. If you would like to use a custom login URL, enter it here.', 'admin-text', 'site-reviews'),
            '<a href="http://developer.wordpress.org/reference/functions/wp_login_url/" target="_blank">wp_login_url()</a>'
        ),
        'type' => 'text',
    ],
    'settings.general.require.register' => [
        'default' => 'no',
        'depends_on' => [
            'settings.general.require.login' => 'yes',
        ],
        'label' => _x('Show Registration Link', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        /* translators: %s is replaced with a link to the "Anyone can register" setting in the WordPress General settings */
        'tooltip' => sprintf(_x('Show a link for a new user to register. The %s Membership option must be enabled in General Settings for this to work.', 'admin-text', 'site-reviews'),
            '<a href="'.admin_url('options-general.php#users_can_register').'">'._x('Anyone can register', 'admin-text', 'site-reviews').'</a>'
        ),
        'type' => 'yes_no',
    ],
    'settings.general.require.register_url' => [
        'class' => 'large-text',
        'default' => '',
        'depends_on' => [
            'settings.general.require.login' => 'yes',
            'settings.general.require.register' => 'yes',
        ],
        'label' => _x('Custom Registration URL', 'admin-text', 'site-reviews'),
        'placeholder' => wp_registration_url(),
        'sanitizer' => 'url',
        /* translators: %s is replaced with a link to the "wp_registration_url" function documentation */
        'tooltip' => sprintf(_x('Site Reviews uses the %s function to get the registration URL. If you would like to use a custom registration URL, enter it here.', 'admin-text', 'site-reviews'),
            '<a href="http://developer.wordpress.org/reference/functions/wp_registration_url/" target="_blank">wp_registration_url()</a>'
        ),
        'type' => 'text',
    ],
    'settings.general.multilingual' => [
        'class' => 'regular-text',
        'default' => '',
        'description' => _x('If you are assigning reviews to your pages, this integration will tell Site Reviews to assign reviews to all languages of the assigned page instead of only the page the review was submitted on.', 'admin-text', 'site-reviews'),
        'label' => _x('Multilingual', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('No Integration', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('If you are assigning reviews to your pages, this integration will tell Site Reviews to assign reviews to all languages of the assigned page instead of only the page the review was submitted on.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.general.notifications' => [
        'default' => [],
        'label' => _x('Notifications', 'admin-text', 'site-reviews'),
        'options' => [
            'admin' => _x('Send to administrator', 'admin-text', 'site-reviews').' <code>'.(string) get_option('admin_email').'</code>',
            'author' => _x('Send to author of the page that the review is assigned to', 'admin-text', 'site-reviews'),
            'custom' => _x('Send to one or more email addresses', 'admin-text', 'site-reviews'),
            'discord' => _x('Send to <a href="https://discord.com/" target="_blank">Discord</a> channel', 'admin-text', 'site-reviews'),
            'slack' => _x('Send to <a href="https://slack.com/" target="_blank">Slack</a>', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'array-string',
        'tooltip' => _x('Select the notification recipients.', 'admin-text', 'site-reviews'),
        'type' => 'checkbox',
    ],
    'settings.general.notification_discord' => [
        'class' => 'large-text',
        'default' => '',
        'depends_on' => [
            'settings.general.notifications' => ['discord'],
        ],
        'label' => _x('Discord Webhook URL', 'admin-text', 'site-reviews'),
        'sanitizer' => 'url:discord.com',
        /* translators: %s is replaced with a link to the "create a webhook" Discord support URL */
        'tooltip' => sprintf(_x('To send notifications to a Discord channel, %s and then paste the URL in the field.', 'admin-text', 'site-reviews'),
            '<a href="https://support.discord.com/hc/en-us/articles/228383668-Intro-to-Webhooks" target="_blank">'._x('create a webhook', 'admin-text', 'site-reviews').'</a>'
        ),
        'type' => 'secret',
    ],
    'settings.general.notification_slack' => [
        'class' => 'large-text',
        'default' => '',
        'depends_on' => [
            'settings.general.notifications' => ['slack'],
        ],
        'label' => _x('Slack Webhook URL', 'admin-text', 'site-reviews'),
        'sanitizer' => 'url:hooks.slack.com',
        /* translators: %s is replaced with a link to the "create an Incoming Webhook" Slack support URL */
        'tooltip' => sprintf(_x('To send notifications to a Slack channel, %s and then paste the URL in the field.', 'admin-text', 'site-reviews'),
            '<a href="https://api.slack.com/incoming-webhooks" target="_blank">'._x('create an Incoming Webhook', 'admin-text', 'site-reviews').'</a>'
        ),
        'type' => 'secret',
    ],
    'settings.general.notification_from' => [
        'default' => '',
        'label' => _x('Send Emails From', 'admin-text', 'site-reviews'),
        'placeholder' => get_option('admin_email'),
        'sanitizer' => 'email:{admin_email}',
        'tooltip' => sprintf(
            /* translators: 1: the {admin_email} tag, 2: a link to the Administration Email Address setting of WordPress */
            _x('The emails are sent from this address. Use %1$s to use the %2$s. If emails are not sending, make sure that this email address uses the same domain as your website.', 'admin-text', 'site-reviews'),
            '<code>{admin_email}</code>',
            sprintf('<a href="%s">%s</a>', esc_url(admin_url('options-general.php')), __('Administration Email Address')) // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
        ),
        'type' => 'text',
    ],
    'settings.general.notification_email' => [
        'default' => '',
        'depends_on' => [
            'settings.general.notifications' => ['custom'],
        ],
        'label' => _x('Send Emails To', 'admin-text', 'site-reviews'),
        'placeholder' => esc_attr_x('Separate multiple emails with a comma', 'admin-text', 'site-reviews'),
        'sanitizer' => 'emails',
        'tooltip' => _x('Separate multiple emails with a comma', 'admin-text', 'site-reviews'),
        'type' => 'text',
    ],
    'settings.general.notification_message' => [
        'autosize' => true,
        'default' => glsr()->build('templates/notification'),
        'depends_on' => [
            'settings.general.notifications' => ['admin', 'author', 'custom'],
        ],
        'label' => _x('Notification Template', 'admin-text', 'site-reviews'),
        'rows' => 3,
        'sanitizer' => 'text-html:a',
        'tags' => glsr('Modules\Html\TemplateTags')->filteredTags([
            'exclude' => [
                'admin_email',
                'review_link',
                'review_response',
                'review_type',
                'verified_date',
                'verify_url',
            ],
        ]),
        'test_email' => 'notification',
        'tooltip' => _x('If you are sending notifications to Slack then this template will only be used as a fallback in the event that <a href="https://api.slack.com/docs/attachments" target="_blank">Message Attachments</a> have been disabled.', 'admin-text', 'site-reviews'),
        'type' => 'textarea',
    ],
    'settings.reviews.date.format' => [
        'class' => 'regular-text',
        'default' => '',
        'label' => _x('Date Format', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('Use the default date format', 'admin-text', 'site-reviews'),
            'relative' => _x('Use a relative date format', 'admin-text', 'site-reviews'),
            'custom' => _x('Use a custom date format', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        /* translators: %s is replaced with a link to the date format option in the WordPress settings */
        'tooltip' => sprintf(_x('The default date format is the one set in your %s.', 'admin-text', 'site-reviews'),
            '<a href="'.admin_url('options-general.php#date_format_custom').'">'._x('WordPress settings', 'admin-text', 'site-reviews').'</a>'
        ),
        'type' => 'select',
    ],
    'settings.reviews.date.custom' => [
        'default' => get_option('date_format'),
        'depends_on' => [
            'settings.reviews.date.format' => 'custom',
        ],
        'label' => _x('Custom Date Format', 'admin-text', 'site-reviews'),
        'sanitizer' => 'date-format',
        'tooltip' => _x('Enter a custom date format (<a href="https://wordpress.org/support/article/formatting-date-and-time/" target="_blank">documentation on date and time formatting</a>).', 'admin-text', 'site-reviews'),
        'type' => 'text',
    ],
    'settings.reviews.name.format' => [
        'class' => 'regular-text',
        'default' => '',
        'label' => _x('Name Format', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('Use the name as given', 'admin-text', 'site-reviews'),
            'first' => _x('Use the first name only', 'admin-text', 'site-reviews'),
            'first_initial' => _x('Convert first name to an initial', 'admin-text', 'site-reviews'),
            'last_initial' => _x('Convert last name to an initial', 'admin-text', 'site-reviews'),
            'initials' => _x('Convert to all initials', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Choose how author names are shown in your reviews.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.reviews.name.initial' => [
        'class' => 'regular-text',
        'default' => '',
        'depends_on' => [
            'settings.reviews.name.format' => ['first_initial', 'last_initial', 'initials'],
        ],
        'label' => _x('Initial Format', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('Initial with a space', 'admin-text', 'site-reviews'),
            'period' => _x('Initial with a period', 'admin-text', 'site-reviews'),
            'period_space' => _x('Initial with a period and a space', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Choose how the initial is displayed.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.reviews.assignment' => [
        'class' => 'regular-text',
        'default' => 'strict',
        'description' => sprintf('%s<br>%s',
            _x('Loose Assignment: display reviews assigned to the values of this option <code>OR</code> that option.', 'admin-text', 'site-reviews'),
            _x('Strict Assignment: display reviews assigned to the values of this option <code>AND</code> that option.', 'admin-text', 'site-reviews'),
        ),
        'label' => _x('Review Assignment', 'admin-text', 'site-reviews'),
        'options' => [
            'loose' => _x('Loose Assignment (slower database queries)', 'admin-text', 'site-reviews'),
            'strict' => _x('Strict Assignment (faster database queries)', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('This setting determines how the assignment options (<code>assigned_posts</code>, <code>assigned_terms</code>, and <code>assigned_users</code>) work together in the reviews and summary shortcodes and blocks.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.reviews.assigned_links' => [
        'default' => 'yes',
        'label' => _x('Enable Assigned Links', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('This will display a link to the assigned posts of a review.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.reviews.avatars' => [
        'default' => 'yes',
        'label' => _x('Enable Avatars', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('The avatars are generated from the email address of the reviewer using <a href="https://gravatar.com" target="_blank">Gravatar</a>.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.reviews.avatars_fallback' => [
        'class' => 'regular-text',
        'default' => 'initials',
        'depends_on' => [
            'settings.reviews.avatars' => 'yes',
        ],
        'label' => _x('Fallback Avatar', 'admin-text', 'site-reviews'),
        'options' => [
            'custom' => _x('Custom Image URL', 'admin-text', 'site-reviews'),
            'identicon' => _x('Identicon (geometric patterns)', 'admin-text', 'site-reviews'),
            'initials' => _x('Initials (initials of reviewer\'s name)', 'admin-text', 'site-reviews'),
            'monsterid' => _x('Monster (monsters with generated faces)', 'admin-text', 'site-reviews'),
            'mystery' => _x('Mystery (silhouetted outline of a person)', 'admin-text', 'site-reviews'),
            'none' => _x('None (select this if you want an avatar plugin to manage the fallback avatar)', 'admin-text', 'site-reviews'),
            'pixels' => _x('Pixel Avatars (locally generated)', 'admin-text', 'site-reviews'),
            'retro' => _x('Retro (8-bit arcade-style pixelated faces)', 'admin-text', 'site-reviews'),
            'robohash' => _x('Robohash (robots with generated faces)', 'admin-text', 'site-reviews'),
            'wavatar' => _x('Wavatar (faces with generated features)', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('This image is displayed when there is no avatar.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.reviews.avatars_fallback_url' => [
        'class' => 'large-text',
        'default' => '',
        'depends_on' => [
            'settings.reviews.avatars' => 'yes',
            'settings.reviews.avatars_fallback' => 'custom',
        ],
        'label' => _x('Fallback Avatar URL', 'admin-text', 'site-reviews'),
        'sanitizer' => 'url',
        'tooltip' => _x('Enter a custom image URL to use as the fallback avatar.', 'admin-text', 'site-reviews'),
        'type' => 'text',
    ],
    'settings.reviews.avatars_regenerate' => [
        'default' => 'no',
        'depends_on' => [
            'settings.reviews.avatars' => 'yes',
        ],
        'label' => _x('Regenerate Avatars', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('This will regenerate the avatar whenever a local review is shown.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.reviews.avatars_size' => [
        'after' => _x('pixels', 'avatar size (admin-text)', 'site-reviews'),
        'default' => 40,
        'depends_on' => [
            'settings.reviews.avatars' => 'yes',
        ],
        'label' => _x('Avatar Size', 'admin-text', 'site-reviews'),
        'min' => 16,
        'sanitizer' => 'min:16',
        'tooltip' => _x('Set the height/width of the avatar in pixels.', 'admin-text', 'site-reviews'),
        'type' => 'number',
    ],
    'settings.reviews.excerpts' => [
        'default' => 'yes',
        'label' => _x('Enable Excerpts', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('Display an excerpt instead of the full review.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.reviews.excerpts_action' => [
        'class' => 'regular-text',
        'default' => '',
        'depends_on' => [
            'settings.reviews.excerpts' => 'yes',
        ],
        'label' => _x('Excerpt Action', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('Collapse/Expand the review', 'admin-text', 'site-reviews'),
            'modal' => _x('Display the review in a modal', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => 'The action that is performed when you click the "Read more" link',
        'type' => 'select',
    ],
    'settings.reviews.excerpts_length' => [
        'after' => _x('words', 'exceprt length (admin-text)', 'site-reviews'),
        'default' => 55,
        'depends_on' => [
            'settings.reviews.excerpts' => 'yes',
        ],
        'label' => _x('Excerpt Length', 'admin-text', 'site-reviews'),
        'sanitizer' => 'min:0',
        'tooltip' => _x('Set the excerpt length.', 'admin-text', 'site-reviews'),
        'type' => 'number',
    ],
    'settings.reviews.fallback' => [
        'default' => 'yes',
        /* translators: %s: the default fallback text */
        'description' => sprintf(_x('The default text is: %s', 'admin-text', 'site-reviews'),
            '<code>'.__('There are no reviews yet. Be the first one to write one.', 'site-reviews').'</code>'
        ),
        'label' => _x('Enable Fallback Text', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        /* translators: %s: link to the Strings settings page */
        'tooltip' => sprintf(_x('Display the fallback text when there are no reviews to display. This can be changed on the %s page. You may also override this by using the "fallback" option on the shortcode.', 'admin-text', 'site-reviews'),
            glsr_admin_link('settings.strings', _x('Strings', 'admin-text', 'site-reviews'))
        ),
        'type' => 'yes_no',
    ],
    'settings.reviews.geolocation' => [
        'default' => 'no',
        'label' => _x('Enable Geolocation', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('The geographic location is extracted from the IP address of the reviewer.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.reviews.geolocation_format' => [
        'class' => 'regular-text',
        'default' => 'flag',
        'depends_on' => [
            'settings.reviews.geolocation' => 'yes',
        ],
        /* translators: %s: link to the Geolocate Reviews tool */
        'description' => sprintf(_x('Use the %s tool to extract geolocation from existing reviews.', 'admin-text', 'site-reviews'),
            glsr_admin_link('tools.general', _x('Geolocate Reviews', 'admin-text', 'site-reviews'), '#tools-geolocate-reviews')
        ),
        'label' => _x('Geolocation Format', 'admin-text', 'site-reviews'),
        'options' => [
            'flag' => _x('Display the flag', 'admin-text', 'site-reviews'),
            'flag_country' => _x('Display the flag and country', 'admin-text', 'site-reviews'),
            'flag_city_region' => _x('Display the flag, city, and region/state', 'admin-text', 'site-reviews'),
            'country' => _x('Display the country', 'admin-text', 'site-reviews'),
            'city_region' => _x('Display the city and region/state', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Choose how the geographic location of the reviewer is displayed in the review.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.reviews.pagination.url_parameter' => [
        'default' => 'yes',
        'description' => sprintf(
            /* translators: %1$s: link to the robots.txt website, %2$s: the robots.txt rules to add */
            _x('If you would like to keep the pagination links but prevent search engines from indexing them, add the following lines to your %1$s file: %2$s', 'admin-text', 'site-reviews'),
            '<a href="https://www.robotstxt.org/" target="_blank">robots.txt</a>',
            '<br><code>user-agent: *</code>'.
            '<br><code>Disallow: /*?'.glsr()->constant('PAGED_QUERY_VAR').'=*</code>'.
            '<br><code>Disallow: /*?*'.glsr()->constant('PAGED_QUERY_VAR').'=*</code>'
        ),
        'label' => esc_html_x('Enable Paginated URLs', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        /* translators: %s: the pagination URL parameter */
        'tooltip' => sprintf(_x('Paginated URLs include the %s URL parameter.', 'admin-text', 'site-reviews'),
            '<code>?'.glsr()->constant('PAGED_QUERY_VAR').'={page_number}</code>'
        ),
        'type' => 'yes_no',
    ],
    'settings.schema.integration.plugin' => [
        'class' => 'regular-text',
        'default' => '',
        'label' => _x('Integrate with plugin', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('No Integration', 'admin-text', 'site-reviews'),
            'rankmath' => _x('RankMath Pro', 'plugin name (admin-text)', 'site-reviews'),
            'saswp' => _x('Schema & Structured Data for WP & AMP', 'plugin name (admin-text)', 'site-reviews'),
            'schema_pro' => _x('Schema Pro', 'plugin name (admin-text)', 'site-reviews'),
            'seopress' => _x('SEOPress Pro', 'plugin name (admin-text)', 'site-reviews'),
            'yoast_seo' => _x('Yoast SEO', 'plugin name (admin-text)', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Integrate Site Reviews with a third-party schema plugin?', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.schema.type.default' => [
        'class' => 'regular-text',
        'default' => 'LocalBusiness',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
        ],
        'label' => _x('Default Schema Type', 'admin-text', 'site-reviews'),
        'options' => [
            'LocalBusiness' => _x('Local Business', 'admin-text', 'site-reviews'),
            'Product' => _x('Product', 'admin-text', 'site-reviews'),
            'custom' => _x('Custom', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        /* translators: %s: link to the Custom Fields metabox documentation */
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_type</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'select',
    ],
    'settings.schema.type.custom' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'custom',
        ],
        'label' => _x('Custom Schema Type', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        /* translators: %1$s: opening link tag, %2$s: closing link tag */
        'tooltip' => sprintf(_x('Google limits the schema types that can trigger review rich results in search. To learn more, please %1$sread this%2$s.', 'admin-text', 'site-reviews'),
            '<a href="https://developers.google.com/search/blog/2019/09/making-review-rich-results-more-helpful" target="_blank">',
            '</a>'
        ),
        'type' => 'text',
    ],
    'settings.schema.name.default' => [
        'class' => 'regular-text',
        'default' => 'post',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
        ],
        'label' => _x('Default Name', 'admin-text', 'site-reviews'),
        'options' => [
            'post' => _x('Use the current page title', 'admin-text', 'site-reviews'),
            'custom' => _x('Enter a custom title', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_name</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'select',
    ],
    'settings.schema.name.custom' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.name.default' => 'custom',
        ],
        'label' => _x('Custom Name', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('Enter a custom title', 'admin-text', 'site-reviews'),
        'type' => 'text',
    ],
    'settings.schema.description.default' => [
        'class' => 'regular-text',
        'default' => 'post',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
        ],
        'label' => _x('Default Description', 'admin-text', 'site-reviews'),
        'options' => [
            'post' => _x('Use the current page excerpt', 'admin-text', 'site-reviews'),
            'custom' => _x('Enter a custom description', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_description</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'select',
    ],
    'settings.schema.description.custom' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.description.default' => 'custom',
        ],
        'label' => _x('Custom Description', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('Enter a custom description', 'admin-text', 'site-reviews'),
        'type' => 'text',
    ],
    'settings.schema.url.default' => [
        'class' => 'regular-text',
        'default' => 'post',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
        ],
        'label' => _x('Default URL', 'admin-text', 'site-reviews'),
        'options' => [
            'post' => _x('Use the current page URL', 'admin-text', 'site-reviews'),
            'custom' => _x('Enter a custom URL', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_url</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'select',
    ],
    'settings.schema.url.custom' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.url.default' => 'custom',
        ],
        'label' => _x('Custom URL', 'admin-text', 'site-reviews'),
        'sanitizer' => 'url',
        'tooltip' => _x('Enter a custom URL', 'admin-text', 'site-reviews'),
        'type' => 'text',
    ],
    'settings.schema.image.default' => [
        'class' => 'regular-text',
        'default' => 'post',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
        ],
        'label' => _x('Default Image', 'admin-text', 'site-reviews'),
        'options' => [
            'post' => _x('Use the featured image of the current page', 'admin-text', 'site-reviews'),
            'custom' => _x('Enter a custom image URL', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_image</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'select',
    ],
    'settings.schema.image.custom' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.image.default' => 'custom',
        ],
        'label' => _x('Custom Image URL', 'admin-text', 'site-reviews'),
        'sanitizer' => 'url',
        'tooltip' => _x('Enter a custom image URL', 'admin-text', 'site-reviews'),
        'type' => 'text',
    ],
    'settings.schema.address' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'LocalBusiness',
        ],
        'label' => _x('Address', 'admin-text', 'site-reviews'),
        'placeholder' => esc_attr_x('60 29th Street #343, San Francisco, CA 94110, US', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_address</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'text',
    ],
    'settings.schema.telephone' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'LocalBusiness',
        ],
        'label' => _x('Telephone Number', 'admin-text', 'site-reviews'),
        'placeholder' => esc_attr_x('+1 (877) 273-3049', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_telephone</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'text',
    ],
    'settings.schema.pricerange' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'LocalBusiness',
        ],
        'label' => _x('Price Range', 'admin-text', 'site-reviews'),
        'placeholder' => esc_attr_x('$$-$$$', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_pricerange</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'text',
    ],
    'settings.schema.offertype' => [
        'class' => 'regular-text',
        'default' => 'AggregateOffer',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'Product',
        ],
        'label' => _x('Offer Type', 'admin-text', 'site-reviews'),
        'options' => [
            'AggregateOffer' => _x('AggregateOffer', 'admin-text', 'site-reviews'),
            'Offer' => _x('Offer', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_offertype</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'select',
    ],
    'settings.schema.price' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'Product',
            'settings.schema.offertype' => 'Offer',
        ],
        'label' => _x('Price', 'admin-text', 'site-reviews'),
        'placeholder' => '50.00',
        'sanitizer' => 'numeric',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_price</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'text',
    ],
    'settings.schema.lowprice' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'Product',
            'settings.schema.offertype' => 'AggregateOffer',
        ],
        'label' => _x('Low Price', 'admin-text', 'site-reviews'),
        'placeholder' => '10.00',
        'sanitizer' => 'numeric',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_lowprice</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'text',
    ],
    'settings.schema.highprice' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'Product',
            'settings.schema.offertype' => 'AggregateOffer',
        ],
        'label' => _x('High Price', 'admin-text', 'site-reviews'),
        'placeholder' => '100.00',
        'sanitizer' => 'numeric',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_highprice</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'text',
    ],
    'settings.schema.pricecurrency' => [
        'default' => '',
        'depends_on' => [
            'settings.schema.integration.plugin' => '',
            'settings.schema.type.default' => 'Product',
        ],
        'label' => _x('Price Currency', 'admin-text', 'site-reviews'),
        'placeholder' => esc_attr_x('USD', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => sprintf(_x('You can use the %s to override this value on your page. The Custom Field name to use is:', 'admin-text', 'site-reviews').' <code>schema_pricecurrency</code>',
            sprintf('<a href="https://wordpress.org/support/article/custom-fields/" target="_blank">%s</a>', _x('Custom Fields metabox', 'admin-text', 'site-reviews'))
        ),
        'type' => 'text',
    ],
    'settings.forms.autofill' => [
        'default' => ['email', 'name'],
        'description' => _x('Choose which fields should be autofilled with the details of the logged in user.', 'admin-text', 'site-reviews'),
        'label' => _x('Autofill Fields', 'admin-text', 'site-reviews'),
        'options' => [
            'name' => _x('Name', 'admin-text', 'site-reviews'),
            'email' => _x('Email', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'array-string',
        'tooltip' => _x('Choose which fields should be autofilled with the details of the logged in user.', 'admin-text', 'site-reviews'),
        'type' => 'checkbox',
    ],
    'settings.forms.required' => [
        'description' => _x('Choose which fields should be required (mandatory) instead of optional.', 'admin-text', 'site-reviews'),
        'default' => ['content', 'email', 'name', 'rating', 'terms', 'title'],
        'label' => _x('Required Fields', 'admin-text', 'site-reviews'),
        'options' => [
            'rating' => _x('Rating', 'admin-text', 'site-reviews'),
            'title' => _x('Title', 'admin-text', 'site-reviews'),
            'content' => _x('Review', 'admin-text', 'site-reviews'),
            'name' => _x('Name', 'admin-text', 'site-reviews'),
            'email' => _x('Email', 'admin-text', 'site-reviews'),
            'terms' => _x('Terms', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'array-string',
        'tooltip' => _x('Choose which fields should be required (mandatory) instead of optional.', 'admin-text', 'site-reviews'),
        'type' => 'checkbox',
    ],
    'settings.forms.limit' => [
        'class' => 'regular-text',
        'default' => '',
        'label' => _x('Limit Reviews', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('No Limit', 'admin-text', 'site-reviews'),
            'email' => _x('By Email Address', 'admin-text', 'site-reviews'),
            'ip_address' => _x('By IP Address', 'admin-text', 'site-reviews'),
            'username' => _x('By Username (will only work for registered users)', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Limits the number of reviews that can be submitted to one-per-person.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.limit_time' => [
        'after' => _x('days', 'limit time (admin-text)', 'site-reviews'),
        'default' => 7,
        'depends_on' => [
            'settings.forms.limit' => ['email', 'ip_address', 'username'],
        ],
        'label' => _x('Limit Reviews For', 'admin-text', 'site-reviews'),
        'min' => 0,
        'sanitizer' => 'min:0',
        'tooltip' => _x('Set the amount of days that the review limits apply for. "0" means the limit applies forever.', 'admin-text', 'site-reviews'),
        'type' => 'number',
    ],
    'settings.forms.limit_assignments' => [
        'default' => ['assigned_posts'],
        'depends_on' => [
            'settings.forms.limit' => ['email', 'ip_address', 'username'],
        ],
        'label' => _x('Restrict Limits To', 'admin-text', 'site-reviews'),
        'options' => [
            'assigned_posts' => _x('Assigned Posts', 'admin-text', 'site-reviews'),
            'assigned_terms' => _x('Assigned Terms', 'admin-text', 'site-reviews'),
            'assigned_users' => _x('Assigned Users', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'array-string',
        'tooltip' => sprintf('%s %s',
            _x('Select which assignments the review limits should be restricted to.', 'admin-text', 'site-reviews'),
            _x('The review limits use strict assignment, i.e. <code>restrict limits to reviews assigned to this AND this</code>.', 'admin-text', 'site-reviews')
        ),
        'type' => 'checkbox',
    ],
    'settings.forms.limit_whitelist.email' => [
        'autosize' => true,
        'class' => 'code',
        'default' => '',
        'depends_on' => [
            'settings.forms.limit' => ['email'],
        ],
        'label' => _x('Email Whitelist', 'admin-text', 'site-reviews'),
        'rows' => 3,
        'sanitizer' => 'text-raw',
        'tooltip' => _x('One Email per line. All emails in the whitelist will be excluded from the review submission limit.', 'admin-text', 'site-reviews'),
        'type' => 'textarea',
    ],
    'settings.forms.limit_whitelist.ip_address' => [
        'autosize' => true,
        'class' => 'code',
        'default' => '',
        'depends_on' => [
            'settings.forms.limit' => ['ip_address'],
        ],
        'label' => _x('IP Address Whitelist', 'admin-text', 'site-reviews'),
        'rows' => 3,
        'sanitizer' => 'text-raw',
        'tooltip' => _x('One IP Address per line. All IP Addresses in the whitelist will be excluded from the review submission limit..', 'admin-text', 'site-reviews'),
        'type' => 'textarea',
    ],
    'settings.forms.limit_whitelist.username' => [
        'autosize' => true,
        'class' => 'code',
        'default' => '',
        'depends_on' => [
            'settings.forms.limit' => ['username'],
        ],
        'label' => _x('Username Whitelist', 'admin-text', 'site-reviews'),
        'rows' => 3,
        'sanitizer' => 'text-raw',
        'tooltip' => _x('One Username per line. All registered users with a Username in the whitelist will be excluded from the review submission limit.', 'admin-text', 'site-reviews'),
        'type' => 'textarea',
    ],
    'settings.forms.captcha.integration' => [
        'class' => 'regular-text',
        'default' => '',
        'label' => _x('CAPTCHA', 'admin-text', 'site-reviews'),
        'options' => [ // order is intentional
            '' => _x('Do not use', 'admin-text', 'site-reviews'),
            'turnstile' => _x('Use Cloudflare Turnstile', 'admin-text', 'site-reviews'),
            'friendlycaptcha' => _x('Use Friendly Captcha v1', 'admin-text', 'site-reviews'),
            'friendlycaptcha_v2' => _x('Use Friendly Captcha v2', 'admin-text', 'site-reviews'),
            'hcaptcha' => _x('Use hCaptcha', 'admin-text', 'site-reviews'),
            'procaptcha' => _x('Use Prosopo Procaptcha', 'admin-text', 'site-reviews'),
            'recaptcha_v2_invisible' => _x('Use reCAPTCHA v2 Invisible', 'admin-text', 'site-reviews'),
            'recaptcha_v3' => _x('Use reCAPTCHA v3', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('CAPTCHAs (Completely Automated Public Turing test to tell Computers and Humans Apart) are anti-bot solutions that protect forms from spam.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.friendlycaptcha.key' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => [
                'friendlycaptcha',
                'friendlycaptcha_v2',
            ],
        ],
        'label' => _x('Site Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('<a href="https://friendlycaptcha.com/signup" target="_blank">Friendly Captcha</a> is privacy-first Schrems II and GDPR compliant anti-bot solution.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.friendlycaptcha.secret' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => [
                'friendlycaptcha',
                'friendlycaptcha_v2',
            ],
        ],
        'label' => _x('API Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('<a href="https://friendlycaptcha.com/signup" target="_blank">Friendly Captcha</a> is privacy-first Schrems II and GDPR compliant anti-bot solution.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.hcaptcha.key' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['hcaptcha'],
        ],
        'label' => _x('Site Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('hCaptcha is an anti-bot solution that protects user privacy. It is the most popular reCAPTCHA alternative. To use it, you will need to <a href="https://dashboard.hcaptcha.com/" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.hcaptcha.secret' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['hcaptcha'],
        ],
        'label' => _x('Secret Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('hCaptcha is an anti-bot solution that protects user privacy. It is the most popular reCAPTCHA alternative. To use it, you will need to <a href="https://dashboard.hcaptcha.com/" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.procaptcha.key' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['procaptcha'],
        ],
        'label' => _x('Site Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('<a href="https://prosopo.io/" target="_blank">Prosopo Procaptcha</a> is a GDPR compliant and privacy friendly anti-bot solution. To use it, you will need to <a href="https://portal.prosopo.io/" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.procaptcha.secret' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['procaptcha'],
        ],
        'label' => _x('Secret Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('<a href="https://prosopo.io/" target="_blank">Prosopo Procaptcha</a> is a GDPR compliant and privacy friendly anti-bot solution. To use it, you will need to <a href="https://portal.prosopo.io/" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.procaptcha.type' => [
        'class' => 'regular-text',
        'default' => 'frictionless',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['procaptcha'],
        ],
        'label' => _x('CAPTCHA Type', 'admin-text', 'site-reviews'),
        'options' => [
            'frictionless' => _x('Frictionless (invisible to the user)', 'admin-text', 'site-reviews'),
            'image' => _x('Image Captcha (identify objects in images)', 'admin-text', 'site-reviews'),
            'pow' => _x('Proof of Work (perform computational tasks)', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('This should match the CAPTCHA Type in your portal settings.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.recaptcha.key' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['recaptcha_v2_invisible'],
        ],
        'label' => _x('Site Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('reCAPTCHA v2 Invisible is a free anti-spam service from Google. To use it, you will need to <a href="https://www.google.com/recaptcha/admin" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.recaptcha.secret' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['recaptcha_v2_invisible'],
        ],
        'label' => _x('Secret Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('reCAPTCHA v2 Invisible is a free anti-spam service from Google. To use it, you will need to <a href="https://www.google.com/recaptcha/admin" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.recaptcha_v3.key' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['recaptcha_v3'],
        ],
        'label' => _x('Site Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('reCAPTCHA v3 is a free anti-spam service from Google. To use it, you will need to <a href="https://www.google.com/recaptcha/admin" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.recaptcha_v3.secret' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['recaptcha_v3'],
        ],
        'label' => _x('Secret Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('reCAPTCHA v3 is a free anti-spam service from Google. To use it, you will need to <a href="https://www.google.com/recaptcha/admin" target="_blank">sign up</a> for an API key pair for your site.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.recaptcha_v3.threshold' => [
        'default' => 0.5,
        'depends_on' => [
            'settings.forms.captcha.integration' => 'recaptcha_v3',
        ],
        'description' => _x('Score threshold should be a value between 0 and 1, default: 0.5', 'admin-text', 'site-reviews'),
        'label' => _x('Score Threshold', 'admin-text', 'site-reviews'),
        'min' => 0,
        'max' => 1,
        'step' => 0.1,
        'sanitizer' => 'numeric',
        'tooltip' => _x('Where 0 is a robot and 1 is a human', 'admin-text', 'site-reviews'),
        'type' => 'number',
    ],
    'settings.forms.turnstile.key' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['turnstile'],
        ],
        'label' => _x('Site Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('Turnstile is Cloudflare’s privacy-first CAPTCHA alternative. To use it, you will need to <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank">obtain</a> a site key and a secret key.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.turnstile.secret' => [
        'default' => '',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['turnstile'],
        ],
        'label' => _x('Secret Key', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('Turnstile is Cloudflare’s privacy-first CAPTCHA alternative. To use it, you will need to <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank">obtain</a> a site key and a secret key.', 'admin-text', 'site-reviews'),
        'type' => 'secret',
    ],
    'settings.forms.captcha.badge' => [
        'class' => 'regular-text',
        'default' => 'bottomleft',
        'depends_on' => [
            'settings.forms.captcha.integration' => ['recaptcha_v2_invisible', 'recaptcha_v3'],
        ],
        'label' => _x('CAPTCHA Placement', 'admin-text', 'site-reviews'),
        'options' => [
            'above' => _x('Above Submit Button', 'admin-text', 'site-reviews'),
            'below' => _x('Below Submit Button', 'admin-text', 'site-reviews'),
            'bottomleft' => _x('Bottom Left', 'admin-text', 'site-reviews'),
            'bottomright' => _x('Bottom Right', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Set the position of the CAPTCHA badge. This option may not work consistently if another plugin is loading reCAPTCHA on the same page as Site Reviews.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.captcha.placement' => [
        'class' => 'regular-text',
        'default' => 'below',
        'depends_on' => [
            'settings.forms.captcha.integration' => [
                'friendlycaptcha',
                'friendlycaptcha_v2',
                'hcaptcha',
                'procaptcha',
                'turnstile',
            ],
        ],
        'label' => _x('CAPTCHA Placement', 'admin-text', 'site-reviews'),
        'options' => [
            'above' => _x('Above Submit Button', 'admin-text', 'site-reviews'),
            'below' => _x('Below Submit Button', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Set the placement of the CAPTCHA widget in the form.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.captcha.theme' => [
        'class' => 'regular-text',
        'default' => 'light',
        'depends_on' => [
            'settings.forms.captcha.integration' => [
                'friendlycaptcha',
                'friendlycaptcha_v2',
                'hcaptcha',
                'procaptcha',
                'recaptcha_v2_invisible',
                'recaptcha_v3',
                'turnstile',
            ],
        ],
        'label' => _x('CAPTCHA Theme', 'admin-text', 'site-reviews'),
        'options' => [
            'light' => _x('Light', 'admin-text', 'site-reviews'),
            'dark' => _x('Dark', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Set the color theme of the CAPTCHA widget.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.captcha.usage' => [
        'class' => 'regular-text',
        'default' => 'all',
        'depends_on' => [
            'settings.forms.captcha.integration' => [
                'friendlycaptcha',
                'friendlycaptcha_v2',
                'hcaptcha',
                'procaptcha',
                'recaptcha_v2_invisible',
                'recaptcha_v3',
                'turnstile',
            ],
        ],
        'label' => _x('CAPTCHA Usage', 'admin-text', 'site-reviews'),
        'options' => [
            'all' => _x('Use for everyone', 'admin-text', 'site-reviews'),
            'guest' => _x('Use only for guest users', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Choose who you want to load the CAPTCHA for.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.akismet' => [
        'default' => 'no',
        'label' => _x('Enable Akismet', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('The <a href="https://akismet.com" target="_blank">Akismet plugin</a> integration provides spam-filtering for your reviews. In order for this setting to have any affect, you will need to first install and activate the Akismet plugin and set up a WordPress.com API key.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.forms.prevent_duplicates' => [
        'class' => 'regular-text',
        'default' => 'no',
        'label' => _x('Prevent Duplicates', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('This will prevent people from submitting multiple reviews with the same content.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.forms.blacklist.integration' => [
        'class' => 'regular-text',
        'default' => 'comments',
        'label' => _x('Blacklist', 'admin-text', 'site-reviews'),
        'options' => [
            '' => _x('Use the Site Reviews Blacklist', 'admin-text', 'site-reviews'),
            'comments' => _x('Use the WordPress Disallowed Comment Keys', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        /* translators: %s: link to the Disallowed Comment Keys setting */
        'tooltip' => sprintf(_x('Choose which Blacklist you would prefer to use for reviews. The %s option can be found in the WordPress Discussion Settings page.', 'admin-text', 'site-reviews'),
            '<a href="'.admin_url('options-discussion.php').'">'._x('Disallowed Comment Keys', 'admin-text', 'site-reviews').'</a>'
        ),
        'type' => 'select',
    ],
    'settings.forms.blacklist.entries' => [
        'autosize' => true,
        'class' => 'code',
        'default' => '',
        'depends_on' => [
            'settings.forms.blacklist.integration' => [''],
        ],
        'label' => _x('Review Blacklist', 'admin-text', 'site-reviews'),
        'rows' => 3,
        'sanitizer' => 'text-raw',
        'tooltip' => _x('One entry or IP address per line. When a review contains any of these entries in its title, content, name, email, or IP address, it will be rejected. It is case-insensitive and will match partial words, so "press" will match "WordPress".', 'admin-text', 'site-reviews'),
        'type' => 'textarea',
    ],
    'settings.forms.blacklist.action' => [
        'class' => 'regular-text',
        'default' => 'unapprove',
        'label' => _x('Blacklist Action', 'admin-text', 'site-reviews'),
        'options' => [
            'unapprove' => _x('Require approval', 'admin-text', 'site-reviews'),
            'reject' => _x('Reject submission', 'admin-text', 'site-reviews'),
        ],
        'sanitizer' => 'text',
        'tooltip' => _x('Choose the action that should be taken when a review is blacklisted.', 'admin-text', 'site-reviews'),
        'type' => 'select',
    ],
    'settings.forms.session_storage' => [
        'default' => 'no',
        'label' => _x('Enable Session Storage', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('Enabling this option will persist field values entered into the review form until either the review is submitted or the browser tab or window is closed.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.advanced.compat' => [
        'default' => 'yes',
        'label' => _x('Compatibility Mode', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        'tooltip' => _x('Enable this setting to keep code working that was written for earlier versions of Site Reviews. Turn it off if your site no longer needs it.', 'admin-text', 'site-reviews'),
        'type' => 'yes_no',
    ],
    'settings.advanced.debug' => [
        'default' => 'no',
        'label' => _x('Debug Mode', 'admin-text', 'site-reviews'),
        'sanitizer' => 'text',
        /* translators: %s: link to the Tools > Console page */
        'tooltip' => sprintf(_x('Enable this setting to enable debug mode, this will log additional information on the %s page and in the browser console. Turn this on when you troubleshoot a problem and turn it off when you are done.', 'admin-text', 'site-reviews'),
            glsr_admin_link('tools.console')
        ),
        'type' => 'yes_no',
    ],
];
