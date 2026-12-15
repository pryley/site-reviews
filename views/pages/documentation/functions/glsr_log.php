<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="fn-glsr_log">
            <span class="glsr-card__title">Log variables to the plugin console</span>
            <span class="glsr-card__badge code">glsr_log()</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="fn-glsr_log" class="inside">
        <?php echo wp_get_admin_notice(
            'An entry at the "debug" level is only logged while Debug Mode is on. You can turn it on with the "Debug Mode" setting on the '.glsr_admin_link('settings.advanced').' page.',
            ['type' => 'warning', 'additional_classes' => ['inline']]
        ); ?>
        <pre><code class="language-php">/**
 * @param null|mixed $var
 * @return \GeminiLabs\SiteReviews\Modules\Console
 */
glsr_log($var = null);</code></pre>
        <p>This chainable function logs a variable (strings, arrays, objects, etc.) to the plugin console with a default logging level of "debug".</p>
        <p>There are eight available logging levels: <code>debug</code>, <code>info</code>, <code>notice</code>, <code>warning</code>, <code>error</code>, <code>critical</code>, <code>alert</code>, and <code>emergency</code>. Since glsr_log() returns an instance of the Console class, you can chain as many logging levels together as needed.</p>
        <p><strong>Example Usage:</strong></p>
        <pre><code class="language-php">glsr_log($var1);
glsr_log()->warning($var2);
glsr_log()->error($var4)->debug($var5);

// OR:

apply_filters('glsr_log', null, $var1);</code></pre>
    <p>Logged entries will be found in the <?php echo glsr_admin_link('tools.console'); ?>.</p>
    </div>
</div>
