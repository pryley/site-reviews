<?php defined('ABSPATH') || exit; ?>

<span class="glsr-search__entry">
    <input type="hidden" name="{{ data.name }}" value="{{ data.id }}" />
    <button type="button" class="glsr-search__remove">
        <span class="glsr-search__remove-icon" aria-hidden="true"></span>
        <span class="screen-reader-text"><?php echo esc_html_x('Remove assignment', 'admin-text', 'site-reviews'); ?></span>
    </button>
    <a href="{{ data.url }}">{{ data.title }}</a>
</span>
