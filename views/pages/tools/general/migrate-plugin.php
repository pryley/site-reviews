<?php defined('ABSPATH') || exit; ?>

<?php if (glsr()->hasPermission('settings')): ?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="tools-migrate-plugin">
            <span class="glsr-card__title dashicons-before dashicons-admin-tools"><?php echo _x('Migrate Plugin', 'admin-text', 'site-reviews'); ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="tools-migrate-plugin" class="inside">
        <p><?php echo _x('Run this tool if your reviews stopped working correctly after upgrading the plugin to the latest version (i.e. read-only reviews, zero-star ratings, missing role capabilities, etc.).', 'admin-text', 'site-reviews'); ?></p>
        <p><?php echo _x('If Site Reviews stopped working after cloning your website or after restoring your website from a backup, click the <strong>Hard Reset</strong> button.', 'admin-text', 'site-reviews'); ?></p>
        <form method="post">
            <?php wp_nonce_field('migrate-plugin'); ?>
            <input type="hidden" name="{{ id }}[_action]" value="migrate-plugin">
            <div>
                <button type="submit" class="glsr-button button button-large button-primary"
                    data-ajax-click
                    data-ajax-scroll
                    data-loading="<?php echo esc_attr_x('Migrating, please wait...', 'admin-text', 'site-reviews'); ?>"
                    data-remove-notice="migration"
                    data-route="migrations"
                ><?php echo _x('Migrate Plugin', 'admin-text', 'site-reviews'); ?>
                </button>
                <button type="submit" class="glsr-button button button-large"
                    data-ajax-click
                    data-ajax-scroll
                    data-args='{"all":1}'
                    data-loading="<?php echo esc_attr_x('Migrating, please wait...', 'admin-text', 'site-reviews'); ?>"
                    data-remove-notice="migration"
                    data-route="migrations"
                ><?php echo _x('Hard Reset', 'admin-text', 'site-reviews'); ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
