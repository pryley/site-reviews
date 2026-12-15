<?php defined('ABSPATH') || exit; ?>

<div class="glsr-search glsr-search--box" id="glsr-search-users">
    <div class="glsr-search__wrap">
        <span class="glsr-spinner"><span class="spinner"></span></span>
        <input type="search" class="glsr-search__input" 
            autocomplete="off" 
            placeholder="<?php echo esc_attr_x('Search by ID or name...', 'admin-text', 'site-reviews'); ?>"
        />
        <span class="glsr-search__results"></span>
    </div>
    <p class="description"><?php echo _x('Search for a user that you would like to assign this review to.', 'admin-text', 'site-reviews'); ?></p>
    <span class="glsr-search__entries description"><?php echo $templates; ?></span>
    <template><?php include glsr()->path('views/partials/editor/assigned-entry.php'); ?></template>
</div>
