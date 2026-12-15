<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="faq-add-review-pagination">
            <span class="glsr-card__title">How do I add pagination to my reviews?</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="faq-add-review-pagination" class="inside">
        <p>To paginate your reviews (i.e. split them up into multiple pages), simply use the "Pagination" setting together with the "Review Count" setting in the Editor Block.</p>
        <p>If you are using the shortcodes, then use the <code>pagination</code> and <code>display</code> options.</p>
        <p>For example, this will display 10 reviews per-page:</p>
        <div class="shortcode-example">
            <pre><code class="language-shortcode">[site_reviews pagination="ajax" display="10"]</code></pre>
        </div>
        <p>To lean more about the available shortcode options and how to use them, please see the <?php echo glsr_admin_link('documentation.shortcodes'); ?> page.</p>
    </div>
</div>
