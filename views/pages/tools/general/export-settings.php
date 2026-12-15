<?php defined('ABSPATH') || exit; ?>

<?php if (glsr()->hasPermission('settings')): ?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="tools-export-plugin-settings">
            <span class="glsr-card__title dashicons-before dashicons-admin-tools"><?php echo _x('Export Settings', 'admin-text', 'site-reviews'); ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="tools-export-plugin-settings" class="inside">
        <p><?php /* translators: %s: link with the text "Import Settings" */ echo sprintf(
            _x('Here you can export your Site Reviews settings to a <code>*.json</code> file. You can use the the %s tool to import the settings on another website.', 'Import Settings (admin-text)', 'site-reviews'),
            glsr_admin_link('tools.general', _x('Import Settings', 'admin-text', 'site-reviews'), '#tools-import-plugin-settings')
        ); ?></p>
        <form method="post">
            <?php wp_nonce_field('export-settings'); ?>
            <input type="hidden" name="{{ id }}[_action]" value="export-settings">
            <div>
                <button type="submit" class="glsr-button button button-large button-primary">
                    <?php echo _x('Export Settings', 'admin-text', 'site-reviews'); ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
