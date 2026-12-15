<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="support-upgrade-guide">
            <span class="glsr-card__title">Upgrade Guide</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="support-upgrade-guide" class="inside">
        <p>Please read the Upgrade Guide after updating to a new major version to ensure that Site Reviews continues to work as expected.</p>
        <p><a class="button" href="<?php echo esc_url(glsr_admin_url('welcome', 'upgrade-guide')); ?>">Read the Upgrade Guide</a></p>
    </div>
</div>
