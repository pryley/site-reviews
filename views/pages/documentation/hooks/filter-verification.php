<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="hooks-manual-verification">
            <span class="glsr-card__title">Enable manual review verification</span>
            <span class="glsr-card__badge code">site-reviews/verification/enabled</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="hooks-manual-verification" class="inside">
        <?php echo wp_get_admin_notice(
            'The recommended method for verifying reviews is to enable the '.glsr_admin_link('settings.general', 'Request Verification').' setting which automatically sends an email to reviewers asking them to verify their review.',
            ['type' => 'warning', 'additional_classes' => ['inline']]
        ); ?>
        <p>Use this hook to enable the ability to manually verify reviews from the WordPress Admin.</p>
        <pre><code class="language-php">/**
 * Enables manual verification of reviews.
 * Paste this in your active theme's functions.php file.
 * @return bool
 */
add_filter('site-reviews/verification/enabled', '__return_true');</code></pre>
    </div>
</div>
