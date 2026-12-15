<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="fn-glsr_trace">
            <span class="glsr-card__title">Log a backtrace to the plugin console</span>
            <span class="glsr-card__badge code">glsr_trace()</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="fn-glsr_trace" class="inside">
        <?php echo wp_get_admin_notice(
            'This function only works while Debug Mode is on. You can turn it on with the "Debug Mode" setting on the '.glsr_admin_link('settings.advanced').' page.',
            ['type' => 'warning', 'additional_classes' => ['inline']]
        ); ?>
        <pre><code class="language-php">/**
 * @param int $limit
 * @return void
 */
glsr_trace($limit = 5);</code></pre>
        <p>This function logs a PHP backtrace to the plugin console. The default limit of stack frames logged is 5.</p>
        <p><strong>Example Usage:</strong></p>
        <pre><code class="language-php">glsr_trace(10);

// OR:

apply_filters('glsr_trace', null, 10);</code></pre>
    <p>The logged backtrace will be found in the <?php echo glsr_admin_link('tools.console'); ?>.</p>
    </div>
</div>
