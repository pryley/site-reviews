<?php defined('ABSPATH') || exit; ?>

<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="faq-create-review">
            <span class="glsr-card__title">How do I create a review with PHP?</span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="faq-create-review" class="inside">
        <p>Site Reviews provides a <?php echo glsr_admin_link('documentation.functions', 'glsr_create_review', '#fn-glsr_create_review'); ?> helper function to easily create a review.</p>
        <p>Here is an example:</p>
        <pre><code class="language-php">if (function_exists('glsr_create_review')) {
    $review = glsr_create_review([
        'rating' => 5,
        'title' => 'Fantastic plugin!',
        'content' => 'This is my review.',
        'name' => 'Jane Doe',
        'email' => 'jane@doe.com',
        'date' => '2020-06-13',
    ]);
}
</code></pre>
    </div>
</div>
