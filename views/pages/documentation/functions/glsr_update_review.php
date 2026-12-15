<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="fn-glsr_update_review">
            <span class="glsr-card__title">Update a review</span>
            <span class="glsr-card__badge code">glsr_update_review()</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="fn-glsr_update_review" class="inside">
        <?php echo wp_get_admin_notice(
            'This function uses basic validation on the provided values. If validation fails, the function will return false and the validation errors will be logged to the '.glsr_admin_link('tools.console').'.',
            ['type' => 'warning', 'additional_classes' => ['inline']]
        ); ?>
        <pre><code class="language-php">/**
 * Default values in the $reviewValues array:
 * - 'assigned_posts' => '',
 * - 'assigned_terms' => '',
 * - 'assigned_users' => '',
 * - 'author_id' => '',
 * - 'avatar' => '',
 * - 'content' => '',
 * - 'date' => '',
 * - 'email' => '',
 * - 'ip_address' => '',
 * - 'is_approved' => '',
 * - 'is_pinned' => '',
 * - 'is_verified' => '',
 * - 'name' => '',
 * - 'rating' => '',
 * - 'terms' => '',
 * - 'title' => '',
 * - 'url' => '',
 * @param int $reviewId  The Post ID of the review
 * @return \GeminiLabs\SiteReviews\Review|false  The updated review or false if the update failed
 */
glsr_update_review($reviewId, array $reviewValues = []);</code></pre>
        <p><strong>Example Usage:</strong></p>
        <p>Any custom keys that are added to the $reviewValues array will be saved into the <code>$review->custom</code> array of the created review. A custom key may only contain lowercase letters (a-z), numbers, underscores, and dashes; any other custom key is ignored.</p>
        <pre><code class="language-php">$review = glsr_update_review(13, [
    'date' => '2021-06-13',
    'title' => 'This is the updated review title!',
    'xyz' => 'This is a custom field!'
]);

// OR:

$review = apply_filters('glsr_update_review', false, 13, [
    'date' => '2021-06-13',
    'title' => 'This is the updated review title!',
    'xyz' => 'This is a custom field!'
]);</code></pre>
        <p><strong>Helpful Tip:</strong></p>
        <p>You can use the <?php echo glsr_admin_link('documentation.functions', 'glsr_debug', '#fn-glsr_debug'); ?> helper function to view the review object that is returned.</p>
        <pre><code class="language-php">glsr_debug($review);</code></pre>
    </div>
</div>
