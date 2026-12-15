<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="faq-limit-review-length">
            <span class="glsr-card__title">How do I limit the submitted review length?</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="faq-limit-review-length" class="inside">
        <p>To restrict the review to a specific number of characters, use the following filter hooks in your theme's <code>functions.php</code> file.</p>
        <p>This example changes the maximum review length to 100 characters.</p>
        <pre><code class="language-php">/**
 * Limit review length to 100 characters in the review form.
 *
 * @param array $config
 * @return array
 */
add_filter('site-reviews/config/forms/review-form', function ($config) {
    if (array_key_exists('content', $config)) {
        $config['content']['maxlength'] = 100;
    }
    return $config;
});

/**
 * Set the review length validation to 100 characters.
 *
 * @param array $rules
 * @return array
 */
add_filter('site-reviews/validation/rules', function ($rules) {
    $rules['content'] = 'required|max:100';
    return $rules;
});</code></pre>
    </div>
</div>
