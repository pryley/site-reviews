<?php defined('ABSPATH') || exit; ?>

<div id="glsr-flyout" class="glsr-flyout">
    <div class="glsr-flyout__items">
        <?php foreach ($items as $index => $item) { ?>
            <a href="<?php echo esc_url($item['url']); ?>"
                class="glsr-flyout__button glsr-flyout__item <?php echo $item['class']; ?>"
                tabindex="0"
                <?php if (wp_parse_url($item['url'], PHP_URL_HOST) !== wp_parse_url(get_home_url(), PHP_URL_HOST)) { ?>
                    rel="noopener noreferrer"
                    target="_blank"
                <?php } ?>
            >
                <div class="glsr-flyout__label">
                    <div><?php echo esc_html($item['title']); ?></div>
                </div>
                <i class="dashicons <?php echo esc_attr($item['icon']); ?>"></i>
            </a>
        <?php } ?>
    </div>
    <a href="javascript:void(0);" class="glsr-flyout__button glsr-flyout__mascot" tabindex="0">
        <div class="glsr-flyout__label">
            <div><?php echo _x('Click me!', 'admin-text', 'site-reviews'); ?></div>
        </div>
        <?php
            echo \GeminiLabs\SiteReviews\Helpers\Svg::get('assets/images/icon.svg', [
                'height' => 60,
                'style' => 'transform: scale(73%);',
            ]);
        ?>
    </a>
</div>
