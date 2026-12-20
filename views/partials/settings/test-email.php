<?php defined('ABSPATH') || exit; ?>

<template id="glsr-test-email-dialog">
    <dialog class="glsr-test-email components-modal__frame has-size-small" aria-labelledby="glsr-test-email-title">
        <div class="components-modal__content" role="document">
            <div class="components-modal__header">
                <div class="components-modal__header-heading-container">
                    <h1 class="components-modal__header-heading" id="glsr-test-email-title"><?php echo esc_html_x('Send a test email', 'admin-text', 'site-reviews'); ?></h1>
                </div>
            </div>
            <form novalidate>
                <div class="glsr-test-email__notice" role="alert"></div>
                <label class="glsr-test-email__label" for="glsr-test-email-to"><?php echo esc_html_x('Send to', 'admin-text', 'site-reviews'); ?></label>
                <input type="email" class="components-text-control__input" id="glsr-test-email-to" value="<?php echo esc_attr(get_bloginfo('admin_email')); ?>" required>
                <div class="glsr-test-email__actions">
                    <button type="button" class="components-button is-next-40px-default-size is-tertiary"><?php echo esc_html_x('Cancel', 'admin-text', 'site-reviews'); ?></button>
                    <button type="submit" class="components-button is-next-40px-default-size is-primary"><?php echo esc_html_x('Send test email', 'admin-text', 'site-reviews'); ?></button>
                </div>
            </form>
        </div>
    </dialog>
</template>
