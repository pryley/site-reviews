<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="fn-glsr_create_review">
            <span class="glsr-card__title">Create a review</span>
            <span class="glsr-card__badge code">glsr_create_review()</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="fn-glsr_create_review" class="inside">
        <?php echo wp_get_admin_notice(
            'This function uses basic validation on the provided values. If validation fails, the function will return false and the validation errors will be logged to the '.glsr_admin_link('tools.console').'.',
            ['type' => 'warning', 'additional_classes' => ['inline']]
        ); ?>
        <pre><code class="language-php">/**
 * Default values in the $reviewValues array:
 * - 'assigned_posts' => '',
 * - 'assigned_terms' => '',
 * - 'assigned_users' => '',
 * - 'avatar' => '',
 * - 'content' => '',
 * - 'date' => '',
 * - 'email' => '',
 * - 'ip_address' => '',
 * - 'is_approved' => true,
 * - 'is_pinned' => false,
 * - 'is_verified' => false,
 * - 'name' => '',
 * - 'rating' => '',
 * - 'terms' => true,
 * - 'title' => '',
 * - 'url' => '',
 * @return \GeminiLabs\SiteReviews\Review|false
 */
glsr_create_review(array $reviewValues = []);</code></pre>
        <p><strong>Example Usage:</strong></p>
        <p>Any custom keys that are added to the $reviewValues array will be saved into the <code>$review->custom</code> array of the created review. A custom key may only contain lowercase letters (a-z), numbers, underscores, and dashes; any other custom key is ignored.</p>
        <pre><code class="language-php">$review = glsr_create_review([
    'assigned_posts' => $post->ID,
    'content' => 'This is my review.',
    'date' => '2018-06-13',
    'email' => 'jane@doe.com',
    'name' => 'Jane Doe',
    'rating' => 5,
    'title' => 'Fantastic plugin!',
    'xyz' => 'This is a custom field!'
]);

// OR:

$review = apply_filters('glsr_create_review', false, [
    'assigned_posts' => $post->ID,
    'content' => 'This is my review.',
    'date' => '2018-06-13',
    'email' => 'jane@doe.com',
    'name' => 'Jane Doe',
    'rating' => 5,
    'title' => 'Fantastic plugin!',
    'xyz' => 'This is a custom field!'
]);</code></pre>
        <p><strong>Helpful Tip:</strong></p>
        <p>You can use the <?php echo glsr_admin_link('documentation.functions', 'glsr_debug', '#fn-glsr_debug'); ?> helper function to view the review object that is returned.</p>
        <pre><code class="language-php">glsr_debug($review);</code></pre>
    </div>
</div>
