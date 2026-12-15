<?php defined('ABSPATH') || exit; ?>
<div class="glsr-card postbox">
    <h3 class="glsr-card__heading">
        <button type="button" class="glsr-card__trigger" aria-expanded="false" aria-controls="integrations-woocommerce">
            <span class="glsr-card__title glsr-card__title--logo">
                <?php 
                    echo \GeminiLabs\SiteReviews\Helpers\Svg::get('assets/images/icons/integrations/woocommerce.svg', [
                        'fill' => 'currentColor',
                        'height' => 24,
                        'width' => 24,
                    ]);
                ?>
                WooCommerce
            </span>
            <span class="glsr-card__icon"></span>
        </button>
    </h3>
    <div id="integrations-woocommerce" class="inside">
        <h3>Enable the WooCommerce integration</h3>
        <p>Go to the <?php echo glsr_admin_link('settings.integrations.woocommerce'); ?> page and enable the integration.</p>
        <p>After the integration is enabled, Site Reviews will automatically be added to the Reviews tab of your Product pages (replacing the old WooCommerce reviews section) and all WooCommerce API calls will return rating and reviews data from Site Reviews.</p>
        <h3>Import your existing Product reviews</h3>
        <p>Use the <?php echo glsr_admin_link('tools.general', _x('Import Product Reviews', 'admin-text', 'site-reviews'), '#tools-import-product-reviews'); ?> tool to import your existing Woocommerce Product reviews into Site Reviews.</p>
        <h3>Show your star ratings in Google Shopping</h3>
        <p>Google shows product ratings in Shopping ads and free listings from a file of your product reviews. Site Reviews can write that file for you.</p>
        <ol>
            <li>Go to the <?php echo glsr_admin_link('settings.integrations.woocommerce'); ?> page, enable the <strong>Google Reviews Feed</strong> setting and save. The address of the feed is then shown under the setting.</li>
            <li>In <a href="https://merchants.google.com/" target="_blank" rel="noopener">Google Merchant Center</a>, join the Product Ratings program.</li>
            <li>Add the address of the feed as a product reviews source and choose how often Google fetches it. Google asks for at least once a month.</li>
        </ol>
        <p>The file is written again once a day. It holds your approved product reviews with each product's GTIN, SKU and brand, which Google uses to match a review to a product. A review needs a rating and some text to be included.</p>
        <p>Google needs at least 50 product reviews before it shows any ratings, and the first ratings can take a few weeks to show.</p>
    </div>
</div>
