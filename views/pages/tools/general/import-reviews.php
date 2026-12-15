<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="tools-import-reviews">
            <span class="glsr-card__title dashicons-before dashicons-admin-tools"><?php echo esc_html_x('Import Reviews', 'admin-text', 'site-reviews'); ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="tools-import-reviews" class="inside">
        <?php echo wp_get_admin_notice(
            sprintf(
                /* translators: %s: link to the UpdraftPlus plugin */
                esc_html_x('Please backup your database before running this tool! You can use the %s plugin to do this.', 'admin-text', 'site-reviews'),
                '<a href="https://wordpress.org/plugins/updraftplus/" target="_blank">UpdraftPlus</a>'
            ).' '.esc_html_x('Any entry in the CSV file that does not contain a required column value will be skipped.', 'admin-text', 'site-reviews')
            .' '.esc_html_x('An entry that matches an existing review is also skipped, even when that review is in the Trash.', 'admin-text', 'site-reviews'),
            ['type' => 'warning', 'additional_classes' => ['inline']]
        ); ?>
        <?php echo wp_get_admin_notice(
            sprintf(
                /* translators: %1$s: link to the WordPress Export tool, %2$s: link to the WordPress Import tool */
                esc_html_x('You can also use the WordPress %1$s and %2$s tools to export and import your reviews and categories.', 'admin-text', 'site-reviews'),
                sprintf('<a href="%s">%s</a>', admin_url('export.php'), esc_html_x('Export', 'admin-text', 'site-reviews')),
                sprintf('<a href="%s">%s</a>', admin_url('import.php'), esc_html_x('Import', 'admin-text', 'site-reviews'))
            ),
            ['type' => 'info', 'additional_classes' => ['inline']]
        ); ?>

        <h3><?php echo esc_html_x('Step 1: Download the CSV template file', 'admin-text', 'site-reviews'); ?></h3>
        <form method="post">
            <?php wp_nonce_field('download-csv-template'); ?>
            <input type="hidden" name="{{ id }}[_action]" value="download-csv-template">
            <div>
                <button type="submit" class="glsr-button button button-large">
                    <?php echo esc_html_x('Download', 'admin-text', 'site-reviews'); ?>
                </button>
            </div>
        </form>

        <h3><?php echo esc_html_x('Step 2: Enter reviews into the CSV file', 'admin-text', 'site-reviews'); ?></h3>
        <p><?php echo esc_html_x('Enter the review details into the template file and save it as "CSV UTF-8". The file may contain the following columns:', 'admin-text', 'site-reviews'); ?></p>
        <table class="glsr-table wp-list-table widefat striped">
            <thead>
                <tr>
                    <th scope="col"><strong><?php echo esc_html_x('Column Name', 'admin-text', 'site-reviews'); ?></strong></th>
                    <th scope="col"><strong><?php echo esc_html_x('Required', 'admin-text', 'site-reviews'); ?></strong></th>
                    <th scope="col"><strong><?php echo esc_html_x('Description', 'admin-text', 'site-reviews'); ?></strong></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (glsr('Commands\Import\DownloadCsvTemplate')->tableData() as $name => $data) { ?>
                    <tr>
                        <td>
                            <p><strong><?php echo esc_html($name); ?></strong></p>
                        </td>
                        <td>
                            <p><?php echo wp_kses_post($data['required']); ?></p>
                        </td>
                        <td>
                            <?php echo wp_kses_post($data['notice']); ?>
                            <p><?php echo wp_kses_post($data['description']); ?></p>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>

        <h3><?php echo esc_html_x('Step 3: Upload the CSV file', 'admin-text', 'site-reviews'); ?></h3>
        <form method="post" class="wp-upload-form" enctype="multipart/form-data" onsubmit="submit.classList.add('is-busy'); submit.disabled = true;">
            <?php wp_nonce_field('import-reviews', '{{ id }}[_nonce]'); ?>
            <input type="hidden" name="{{ id }}[_action]" value="import-reviews">
            <fieldset>
                <div class="glsr-card__wide">
                    <label for="csv_import_file">
                        <?php echo esc_html_x('Import File', 'admin-text', 'site-reviews'); ?>
                    </label>
                    <input type="file" id="csv_import_file" name="import-files" accept="text/csv">
                </div>
                <div>
                    <label for="csv_date_format">
                        <?php echo esc_html_x('Date Format', 'admin-text', 'site-reviews'); ?>
                    </label>
                    <select id="csv_date_format" name="{{ id }}[date_format]" required>
                        <option value=""><?php echo _x('Select the date format', 'admin-text', 'site-reviews'); ?></option>
                        <optgroup label="<?php echo sprintf('%s %s %s', _x('Year', 'admin-text', 'site-reviews'), _x('Month', 'admin-text', 'site-reviews'), _x('Day', 'admin-text', 'site-reviews')); ?>">
                            <option value="Y-m-d">2021-01-13</option>
                            <option value="Y-m-d H:i">2021-01-13 12:00</option>
                            <option value="Y-m-d H:i:s">2021-01-13 12:00:00 (used by the Export Reviews tool)</option>
                            <option value="Y/m/d">2021/01/13</option>
                            <option value="Y/m/d H:i">2021/01/13 12:00</option>
                            <option value="Y/m/d H:i:s">2021/01/13 12:00:00</option>
                        </optgroup>
                        <optgroup label="<?php echo sprintf('%s %s %s', _x('Month', 'admin-text', 'site-reviews'), _x('Day', 'admin-text', 'site-reviews'), _x('Year', 'admin-text', 'site-reviews')); ?>">
                            <option value="m-d-Y">01-13-2021</option>
                            <option value="m-d-Y H:i">01-13-2021 12:00</option>
                            <option value="m-d-Y H:i:s">01-13-2021 12:00:00</option>
                            <option value="m/d/Y">01/13/2021</option>
                            <option value="m/d/Y H:i">01/13/2021 12:00</option>
                            <option value="m/d/Y H:i:s">01/13/2021 12:00:00</option>
                        </optgroup>
                        <optgroup label="<?php echo sprintf('%s %s %s', _x('Day', 'admin-text', 'site-reviews'), _x('Month', 'admin-text', 'site-reviews'), _x('Year', 'admin-text', 'site-reviews')); ?>">
                            <option value="d-m-Y">13-01-2021</option>
                            <option value="d-m-Y H:i">13-01-2021 12:00</option>
                            <option value="d-m-Y H:i:s">13-01-2021 12:00:00</option>
                            <option value="d/m/Y">13/01/2021</option>
                            <option value="d/m/Y H:i">13/01/2021 12:00</option>
                            <option value="d/m/Y H:i:s">13/01/2021 12:00:00</option>
                        </optgroup>
                    </select>
                </div>
                <div>
                    <label for="csv_delimiter">
                        <?php echo esc_html_x('Delimiter', 'admin-text', 'site-reviews'); ?>
                    </label>
                    <select id="csv_delimiter" name="{{ id }}[delimiter]">
                        <option value=""><?php echo _x('Detect automatically', 'admin-text', 'site-reviews'); ?></option>
                        <option value=","><?php echo _x('Comma (,)', 'admin-text', 'site-reviews'); ?></option>
                        <option value=";"><?php echo _x('Semicolon (;)', 'admin-text', 'site-reviews'); ?></option>
                    </select>
                </div>
                <div>
                    <label for="csv_encoding">
                        <?php echo esc_html_x('File Encoding', 'admin-text', 'site-reviews'); ?>
                    </label>
                    <select id="csv_encoding" name="{{ id }}[encoding]">
                        <option value=""><?php echo _x('Detect automatically', 'admin-text', 'site-reviews'); ?></option>
                        <option value="UTF-8"><?php echo _x('Unicode (UTF-8)', 'admin-text', 'site-reviews'); ?></option>
                        <?php foreach (glsr('Database\ImportManager')->encodings() as $encoding => $label) { ?>
                            <option value="<?php echo esc_attr($encoding); ?>"><?php echo esc_html($label); ?></option>
                        <?php } ?>
                    </select>
                </div>
            </fieldset>
            <div>
                <button type="submit" class="glsr-button button button-large button-primary"
                    data-ajax-import
                    data-loading="<?php echo esc_attr_x('Importing reviews, please wait...', 'admin-text', 'site-reviews'); ?>"
                    data-per_page="50"
                ><?php echo _x('Import Reviews', 'admin-text', 'site-reviews'); ?>
                </button>
            </div>
        </form>
    </div>
</div>
