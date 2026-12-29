<?php defined('ABSPATH') || exit; ?>

<div class="glsr-metabox__fields">
    <div class="glsr-field-toggle glsr-metabox__field" data-toggle="edit-details">
        <div class="glsr-label">
            <label><?php echo esc_html_x('Edit Details', 'admin-text', 'site-reviews'); ?></label>
        </div>
        <div class="glsr-input">
            <span class="components-form-toggle <?php echo 'add' === glsr_current_screen()->action ? 'is-checked' : ''; ?>">
                <input type="checkbox" class="components-form-toggle__input"
                    data-edit-review
                    name="<?php echo glsr()->id; ?>[is_editing_review]"
                    <?php checked(glsr_current_screen()->action, 'add'); ?>
                />
                <span class="components-form-toggle__track"></span>
                <span class="components-form-toggle__thumb"></span>
            </span>
        </div>
    </div>
    <?php echo $fields; ?>
</div>
