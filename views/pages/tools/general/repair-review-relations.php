<?php defined('ABSPATH') || exit; ?>

<?php if (glsr()->hasPermission('settings')): ?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="tools-repair-review-relations">
            <span class="glsr-card__title dashicons-before dashicons-admin-tools"><?php echo _x('Repair Review Relations', 'admin-text', 'site-reviews'); ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="tools-repair-review-relations" class="inside">
        <?php if (!empty($myisam_tables)) { ?>
            <?php echo wp_get_admin_notice(
                sprintf(
                    /* translators: %s: link with the text "Optimise Your Database Tables" */
                    _x('Once you have repaired the review relationships, it is recommended that you run the %s tool to prevent the problem from happening again.', 'Optimise Your Database Tables (admin-text)', 'site-reviews'),
                    glsr_admin_link('tools.general', _x('Optimise Your Database Tables', 'admin-text', 'site-reviews'), '#tools-optimise-db-tables')
                ),
                ['type' => 'info', 'additional_classes' => ['inline']]
            ); ?>
        <?php } ?>
        <p><?php echo _x('Site Reviews stores review details in a custom database table, these entries are linked to the review post type in the WordPress posts table using the review\'s Post ID.', 'admin-text', 'site-reviews'); ?></p>
        <p><?php echo _x('This tool will repair the review relationships in your database by removing any review details in the custom database table that do not point to a valid review.', 'admin-text', 'site-reviews'); ?></p>
        <form method="post">
            <?php wp_nonce_field('repair-review-relations'); ?>
            <input type="hidden" name="{{ id }}[_action]" value="repair-review-relations">
            <div>
                <button type="submit" class="glsr-button button button-large button-primary"
                    data-ajax-click
                    data-ajax-scroll
                    data-args='{"invalid":1}'
                    data-loading="<?php echo esc_attr_x('Repairing relations, please wait...', 'admin-text', 'site-reviews'); ?>"
                    data-route="relations-remove"
                ><?php echo _x('Repair Relations', 'admin-text', 'site-reviews'); ?>
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
