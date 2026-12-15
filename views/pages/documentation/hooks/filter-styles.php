<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="hooks-filter-styles">
            <span class="glsr-card__title">Disable the plugin stylesheet</span>
            <span class="glsr-card__badge code">site-reviews/assets/css</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="hooks-filter-styles" class="inside">
        <p>Use this hook if you want to stop the plugin's stylesheets from loading on your website.</p>
        <pre><code class="language-php">/**
 * Disables the Site Reviews stylesheets.
 * Paste this in your active theme's functions.php file.
 * @return bool
 */
add_filter('site-reviews/assets/css', '__return_false');</code></pre>
    </div>
</div>
