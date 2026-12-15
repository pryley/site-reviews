<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="faq-change-font">
            <span class="glsr-card__title">How do I change the font?</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="faq-change-font" class="inside">
        <p>Site Reviews does not impose its own font as most styling is inherited by your theme's stylesheet. However, you can easily customise this with some CSS.</p>
        <pre><code class="language-css">[class*=glsr-] {
    font-family: monospace;
}</code></pre>
    </div>
</div>
