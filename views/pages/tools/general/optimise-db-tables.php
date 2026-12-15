<?php defined('ABSPATH') || exit; ?>

<?php if (glsr('Database\Tables')->isSqlite()) return; ?>

<?php if (glsr()->hasPermission('settings')): ?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="tools-optimise-db-tables">
            <span class="glsr-card__title dashicons-before dashicons-admin-tools"><?php echo _x('Optimise Your Database Tables', 'admin-text', 'site-reviews'); ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="tools-optimise-db-tables" class="inside">
        <?php if (!empty($myisam_tables)) { ?>
            <?php /* translators: %s: link to the UpdraftPlus plugin */ echo wp_get_admin_notice(
                sprintf(
                    _x('Please backup your database before running this tool! You can use the %s plugin to do this.', 'admin-text', 'site-reviews'),
                    '<a href="https://wordpress.org/plugins/updraftplus/" target="_blank">UpdraftPlus</a>'
                ),
                ['type' => 'warning', 'additional_classes' => ['inline']]
            ); ?>
            <p><?php echo _x('The old MyISAM table engine in MySQL was replaced by the InnoDB engine as the default over 10 years ago! If your database tables still use the MyISAM engine, you are missing out on substantial performance and reliability gains that the InnoDB engine provides.', 'admin-text', 'site-reviews'); ?></p>
            <p><?php echo _x('Site Reviews makes use of specific InnoDB engine features in order to perform faster database queries. However, some of your database tables (shown below) are still using the old MyISAM engine. If you convert these tables to use the InnoDB engine, it will make Site Reviews perform faster.', 'admin-text', 'site-reviews'); ?></p>
            <table class="wp-list-table widefat striped" style="margin-bottom:1em;">
                <thead>
                    <tr>
                        <th scope="col"><strong><?php echo _x('Table', 'admin-text', 'site-reviews'); ?></strong></th>
                        <th scope="col"><strong><?php echo _x('Engine', 'admin-text', 'site-reviews'); ?></strong></th>
                        <th scope="col"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($myisam_tables as $table) { ?>
                    <tr data-ajax-hide>
                        <td style="vertical-align:middle;"><?php echo $table; ?></td>
                        <td style="vertical-align:middle;">MyISAM</td>
                        <td style="text-align:right;">
                            <form method="post">
                                <?php wp_nonce_field('convert-table-engine'); ?>
                                <input type="hidden" name="{{ id }}[_action]" value="convert-table-engine">
                                <input type="hidden" name="{{ id }}[table]" value="<?php echo $table; ?>">
                                <div>
                                    <button type="submit" class="glsr-button button button-small"
                                        data-ajax-click
                                        data-loading="<?php echo esc_attr_x('Converting, please wait...', 'admin-text', 'site-reviews'); ?>"
                                        data-route="table-engine"
                                    ><?php echo _x('Convert table engine to InnoDB', 'admin-text', 'site-reviews'); ?>
                                    </button>
                                </div>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        <?php } else { ?>
            <?php echo wp_get_admin_notice(
                _x('Optimisation is unnecessary because your database tables already use the InnoDB engine!', 'admin-text', 'site-reviews').' ✨',
                ['type' => 'success', 'additional_classes' => ['inline']]
            ); ?>
        <?php } ?>
    </div>
</div>
<?php endif; ?>
