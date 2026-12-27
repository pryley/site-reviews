<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox is-fullwidth open">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="true" aria-controls="welcome-v9_0_0">
            <span class="glsr-card__title">Version 9.0</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="welcome-v9_0_0" class="inside">
        <p><em>Release Date &mdash; Unreleased</em></p>
        <p>If your website uses code snippets or a theme with custom Site Reviews templates, please read the <a href="<?php echo esc_url(glsr_admin_url('welcome', 'upgrade-guide')); ?>">Upgrade Guide</a>.</p>

        <h4>✨ New Features</h4>
        <ul>
            <li>Added a "Compatibility Mode" setting that keeps older add-ons, code snippets and blocks working (enabled by default)</li>
            <li>Added a "Debug Mode" setting to help with troubleshooting</li>
            <li>Added a "License Key" setting to activate Site Reviews Premium and install it with one click</li>
            <li>Added a "Send a test email" button to the Notification Template and Verification Template settings</li>
            <li>Added a Google product reviews feed to the SureCart and WooCommerce integrations</li>
            <li>Added a list of the templates in your theme to System Info, it shows which ones are outdated</li>
        </ul>

        <h4>💅🏼 Improved</h4>
        <ul>
            <li>Improved review excerpts, they now work better with Chinese, Japanese and Thai text</li>
            <li>Improved the Import Reviews tool, you can now choose the encoding of your CSV file and download the rows that need fixing</li>
            <li>Improved the Rollback Plugin tool</li>
            <li>Improved the search fields in the admin and blocks</li>
            <li>Improved the tabs and help tooltips on the settings pages</li>
        </ul>

        <h4>⚠️ Changed</h4>
        <ul>
            <li>Changed reviews without a title to no longer show "No Title"</li>
            <li>Changed scripts and styles to only load on pages that use them (if you use a page cache, purge it after updating)</li>
            <li>Changed the Licenses tab to only show when a standalone addon is active</li>
            <li>Changed the minimum required WordPress version to 7.1</li>
            <li>Changed the template tags to use single braces, for example <code>{title}</code> instead of <code>&#123;&#123; title }}</code></li>
        </ul>

        <h4>🚫 Removed</h4>
        <ul>
            <li>Removed the option to combine the plugin's stylesheets and scripts with those of its addons</li>
            <li>Removed the shortcode options deprecated since version 5.0: <code>assign_to</code>, <code>assigned_to</code>, <code>category</code> and <code>user</code></li>
            <li>Removed the Site Reviews button from the Classic Editor, you can type the shortcode instead</li>
        </ul>

        <h4>🐞 Bugs Fixed</h4>
        <ul>
            <li>Fixed accented letters being removed from imported reviews</li>
            <li>Fixed assignments, custom fields and images not copying properly to MultilingualPress translations</li>
            <li>Fixed reviews being able to change the formatting, links or mentions in Discord and Slack notifications</li>
            <li>Fixed some reviews not showing on their assigned pages after a WordPress import</li>
            <li>Fixed special characters, shortcodes and smilies in reviews not showing as typed</li>
            <li>Fixed SureCart reviews being marked as verified when the purchase could not be checked</li>
            <li>Fixed template tags in email links not working with Avada Builder</li>
            <li>Fixed the Blacklist and whitelists not matching some entries</li>
            <li>Fixed the block styles of the submit and load more buttons</li>
            <li>Fixed the category of a review being saved as another category on some older or imported sites</li>
            <li>Fixed the Hide option and sliders of the Site Reviews elements in Avada Builder</li>
            <li>Fixed the next page of reviews and the submission response using the default language on Polylang pages</li>
            <li>Fixed the request to review the plugin returning a month after it was answered</li>
        </ul>

    </div>
</div>
