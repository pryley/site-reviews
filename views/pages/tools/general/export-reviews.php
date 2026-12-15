<?php defined('ABSPATH') || exit;

$form = new \GeminiLabs\SiteReviews\Modules\Html\Form([], [], glsr()->config('export'));

?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="tools-export-reviews">
            <span class="glsr-card__title dashicons-before dashicons-admin-tools"><?php echo _x('Export Reviews', 'admin-text', 'site-reviews'); ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="tools-export-reviews" class="inside">
        <?php echo wp_get_admin_notice(
            sprintf(
                /* translators: %1$s: link to the WordPress Export tool, %2$s: link to the WordPress Import tool */
                _x('You can also use the WordPress %1$s and %2$s tools to export and import your reviews and categories.', 'admin-text', 'site-reviews'),
                sprintf('<a href="%s">%s</a>', admin_url('export.php'), _x('Export', 'admin-text', 'site-reviews')),
                sprintf('<a href="%s">%s</a>', admin_url('import.php'), _x('Import', 'admin-text', 'site-reviews'))
            ),
            ['type' => 'info', 'additional_classes' => ['inline']]
        ); ?>
        <p><?php /* translators: %s: the .csv file extension */ echo sprintf(
            _x('Here you can export your reviews to a %s file. If you are planning to import these reviews into a different website, you may want to export assignment values as slugs\usernames because the IDs on the other website will likely be different.', 'admin-text', 'site-reviews'),
            '<code>*.csv</code>'
        ); ?></p>
        <form method="post">
            <?php wp_nonce_field('export-reviews'); ?>
            <input type="hidden" name="{{ id }}[_action]" value="export-reviews">
            <fieldset>
                <?php echo implode('', $form->visible()); ?>
            </fieldset>
            <div>
                <button type="submit" class="glsr-button button button-large button-primary">
                    <?php echo _x('Export Reviews', 'admin-text', 'site-reviews'); ?>
                </button>
            </div>
        </form>
    </div>
</div>
