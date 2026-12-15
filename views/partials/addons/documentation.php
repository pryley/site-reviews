<?php defined('ABSPATH') || exit; ?>

<?php foreach ($sections as $id => $section) { ?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="">
            <span class="glsr-card__title"><?php echo glsr($id)->name; ?></span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="addon-<?php echo esc_attr($id); ?>" class="inside">
        <?php echo $section; ?>
    </div>
</div>
<?php } ?>
