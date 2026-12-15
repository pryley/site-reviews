<?php defined('ABSPATH') || exit;
    $dir = basename(__FILE__, '.php');
    $files = [];
    $iterator = new DirectoryIterator(trailingslashit(__DIR__).$dir);
    foreach ($iterator as $fileinfo) {
        if ($fileinfo->isFile() && 'php' === $fileinfo->getExtension()) {
            $filename = str_replace('.php', '', $fileinfo->getFilename());
            $files[$filename] = $fileinfo->getPathname();
        }
    }
    $files = glsr()->filterArray("documentation/shortcode/{$dir}", $files);
    ksort($files, SORT_NATURAL);
?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="shortcode-site_reviews_summary">
            <span class="glsr-card__title">Display the rating summary</span>
            <span class="glsr-card__badge code">[site_reviews_summary]</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="shortcode-site_reviews_summary" class="inside">
        <h3>This shortcode displays a rating summary of your reviews.</h3>
        <?php echo wp_get_admin_notice(
            'Each example below demonstrates a different shortcode option. If you need to use multiple options, simply combine the options together (separated with a space) in the same shortcode.',
            ['type' => 'info', 'additional_classes' => ['inline']]
        ); ?>
        <?php
            foreach ($files as $file) {
                include $file;
            }
        ?>
    </div>
</div>
