<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox is-fullwidth">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="upgrade-v8_0_0">
            <span class="glsr-card__title">Version 8.0</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="upgrade-v8_0_0" class="inside">

        <?php echo wp_get_admin_notice(
            'Site Reviews should automatically migrate itself after updating to v8.0. However, if you are experiencing problems after updating, you may need to manually run the '.glsr_admin_link('tools.general', 'Migrate Plugin', '#tools-migrate-plugin').' tool.',
            ['type' => 'warning', 'additional_classes' => ['inline']]
        ); ?>

        <h2>Changes to CSS</h2>
        <p><em>Likelihood Of Impact: <span class="glsr-impact glsr-impact--high">High</span></em></p>
        <ol>
            <li>
                <p><strong>The location of the CSS class attribute in a rendered block or shortcode has changed.</strong></p>
                <p>Previously, after adding a custom class to your block or shortcode, you would target the class attribute in your custom CSS like this:</p>
                <pre><code class="language-css">.glsr .glsr-summary.your-custom-class {}
.glsr .glsr-reviews.your-custom-class {}
.glsr .glsr-review-form.your-custom-class {}</code></pre>
                <p>Now, custom classes are added to the <code>.glsr</code> element so you should do this instead:</p>
                <pre><code class="language-css">.glsr.your-custom-class .glsr-summary {}
.glsr.your-custom-class .glsr-reviews {}
.glsr.your-custom-class .glsr-review-form {}</code></pre>
                <p>If you are using any custom CSS to modify Site Reviews, you should verify that it still works as expected and update it if necessary.</p>
            </li>
            <li>
                <p><strong>Rating Summary CSS class names have changed.</strong></p>
                <pre><code class="language-css">/* version 7.0 */
.glsr-bar {}
.glsr-bar-label {}
.glsr-bar-background {}
.glsr-bar-percent {}

/* version 8.0 */
.glsr-summary-bar {}
.glsr-summary-bar-label {}
.glsr-summary-bar-background {}
.glsr-summary-bar-percent {}</code></pre>
            </li>
        </ol>

        <h2>Changes to Plugin Templates</h2>
        <p><em>Likelihood Of Impact: <span class="glsr-impact glsr-impact--medium">Medium</span></em></p>
        <ol>
            <li>
                <p><strong>The HTML markup of the <code>form/field_checkbox.php</code> template has changed.</strong></p>
                <p>If you copied this template file to your theme, please update it.</p>
            </li>
            <li>
                <p><strong>The HTML markup of the <code>form/field_radio.php</code> template has changed.</strong></p>
                <p>If you copied this template file to your theme, please update it.</p>
            </li>
            <li>
                <p><strong>The HTML markup of the <code>form/submit-button.php</code> template has changed.</strong></p>
                <p>If you copied this template file to your theme, please update it.</p>
            </li>
            <li>
                <p><strong>The HTML markup of the <code>load-more-button.php</code> template has changed.</strong></p>
                <p>If you copied this template file to your theme, please update it.</p>
            </li>
            <li>
                <p><strong>The HTML markup of the <code>review.php</code> template has changed.</strong></p>
                <p>If you copied this template file to your theme, please update it.</p>
            </li>
            <li>
                <p><strong>The <code>ultimatemember/reviews.php</code> template has been renamed.</strong></p>
                <p>If you copied this template file to your theme, please rename it to <code>ultimatemember/profile-reviews.php</code>.</p>
            </li>
        </ol>

        <h2>Action and Filter Hook changes</h2>
        <p><em>Likelihood Of Impact: <span class="glsr-impact glsr-impact--low">Low</span></em></p>
        <ol>
            <li>
                <p><strong>The <code>site-reviews/review/pinned</code> filter hook arguments have changed.</strong></p>
                <p>The first argument of the hook was previously the Post ID of the review but it is now the $review object.</p>
            </li>
            <li>
                <p><strong>The <code>site-reviews/review-form/order</code> filter hook has been removed.</strong></p>
                <p>If you were previously using this hook, you should change it to: <code>site-reviews/review-form/fields/order</code>.</p>
            </li>
            <li>
                <p><strong>The <code>site-reviews/summary/counts</code> filter hook has been removed.</strong></p>
                <p>If you were previously using this hook to change the percentage text to the review count in the Rating Summary, use this CSS instead:</p>
                <pre><code class="language-css">.glsr-summary .glsr-bar-percent::before {
    content: attr(data-reviews);
}</code></pre>
            </li>
        </ol>

    </div>
</div>
