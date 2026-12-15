<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="hooks-filter-form-field-order">
            <span class="glsr-card__title">Customise the review form field order</span>
            <span class="glsr-card__badge code">site-reviews/review-form/order</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="hooks-filter-form-field-order" class="inside">
        <p>Use this hook to customise the order of the fields in the review form used by Site Reviews.</p>
        <p>See the <?php echo glsr_admin_link('documentation.faq', 'FAQ', '#faq-change-form-field-order'); ?> for a detailed example of how to use this hook.</p>
        <pre><code class="language-php">/**
 * Customises the order of the fields used in the Site Reviews review form.
 * Paste this in your active theme's functions.php file.
 * @param array $order
 * @return array
 */
add_filter('site-reviews/review-form/order', function ($order) {
    // modify the $order array here
    return $order;
});</code></pre>
    </div>
</div>
