<?php defined('ABSPATH') || exit; ?>

<?php if (glsr()->hasPermission('settings')): ?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="tools-import-plugin-settings">
            <span class="glsr-card__title dashicons-before dashicons-admin-tools"><?php echo _x('Import Settings', 'admin-text', 'site-reviews'); ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="tools-import-plugin-settings" class="inside">
        <p><?php /* translators: %s: link with the text "Export Settings" */ echo sprintf(
            _x('Here you can import the Site Reviews settings from a <code>*.json</code> file. You can use the the %s tool to export these settings from another website.', 'Export Settings (admin-text)', 'site-reviews'),
            glsr_admin_link('tools.general', _x('Export Settings', 'admin-text', 'site-reviews'), '#tools-export-plugin-settings')
        ); ?></p>
        <form method="post" class="wp-upload-form" enctype="multipart/form-data" onsubmit="submit.disabled = true;">
            <?php wp_nonce_field('import-settings'); ?>
            <input type="hidden" name="{{ id }}[_action]" value="import-settings">
            <fieldset>
                <div>
                    <label for="settings_import_file">
                        <?php echo esc_html_x('Import File', 'admin-text', 'site-reviews'); ?>
                    </label>
                    <input type="file" id="settings_import_file" name="import-files" accept="application/json">
                </div>
            </fieldset>
            <div>
                <button type="submit" class="glsr-button button button-large button-primary"
                    data-expand="#tools-import-plugin-settings"
                    data-loading="<?php echo esc_attr_x('Importing settings, please wait...', 'admin-text', 'site-reviews'); ?>"
                ><?php echo _x('Import Settings', 'admin-text', 'site-reviews'); ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
