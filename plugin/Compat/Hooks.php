<?php

namespace GeminiLabs\SiteReviews\Compat;

use GeminiLabs\SiteReviews\Compat\Controllers\Controller;
use GeminiLabs\SiteReviews\Compat\Controllers\ScriptController;
use GeminiLabs\SiteReviews\Compat\Controllers\V6Controller;
use GeminiLabs\SiteReviews\Compat\Controllers\V7Controller;
use GeminiLabs\SiteReviews\Compat\Controllers\V8Controller;
use GeminiLabs\SiteReviews\Compat\Controllers\V9Controller;
use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Hooks\AbstractHooks;

class Hooks extends AbstractHooks
{
    public function levelPluginsLoaded(): ?int
    {
        return 10;
    }

    /**
     * @action plugins_loaded
     */
    public function onPluginsLoaded(): void
    {
        if (!glsr(OptionManager::class)->get('settings.advanced.compat', 'yes', 'bool')) {
            return;
        }
        if (glsr()->filterBool('support/deprecated/v9', true)) {
            $this->hook(V9Controller::class, [
                ['approvedReviewAjax', 'site-reviews/route/ajax/approved-review'],
                ['fetchPagedReviewsAjax', 'site-reviews/route/ajax/fetch-paged-reviews'],
                ['filterOptimizeAsset', 'wp_enqueue_scripts'],
                ['submitReviewAjax', 'site-reviews/route/ajax/submit-review'],
                ['verifiedReviewAjax', 'site-reviews/route/ajax/verified-review'],
                ['wrapReviewUpdatedCallbacks', 'site-reviews/review/updated', -10],
            ]);
        }
        if (glsr()->filterBool('support/deprecated/v8', true)) {
            $this->hook(V8Controller::class, [
                ['enqueueBlocksScript', 'enqueue_block_editor_assets'],
                ['filterBlockData', 'render_block_data'],
                ['filterReviewFormOrder', 'site-reviews/review-form/fields/order'],
            ]);
        }
        if (glsr()->filterBool('support/deprecated/v7', true)) {
            $this->hook(V7Controller::class, [
                ['filterReviewFormFieldsNormalized', 'site-reviews/review-form/fields/all', 10, 2],
                ['filterWhipWhitelist', 'site-reviews/whip/whitelist'],
            ]);
        }
        if (glsr()->filterBool('support/deprecated/v6', true)) {
            $this->hook(V6Controller::class, [
                ['filterRestApiReviewsProperties', 'site-reviews/rest-api/reviews/schema/properties', 9],
                ['filterRestApiSummaryProperties', 'site-reviews/rest-api/summary/schema/properties', 9],
                ['filterSlackCompose', 'site-reviews/slack/notification'],
                ['reviewSaved', 'site-reviews/review/updated', 10, 2],
            ]);
        }
    }

    public function run(): void
    {
        $this->hook(Controller::class, [
            ['logNotices', 'admin_footer'],
            ['logNotices', 'wp_footer'],
            ['storeFunctionNotice', 'deprecated_function_run', 10, 3],
            ['storeHookNotice', 'deprecated_hook_run', 10, 4],
        ]);
        if (glsr(OptionManager::class)->get('settings.advanced.compat', 'yes', 'bool')) {
            $this->hook(ScriptController::class, [
                ['enqueueCanvasScript', 'enqueue_block_assets', 999],
                ['requireCompatScript', 'admin_print_footer_scripts', 0],
                ['requireCompatScript', 'wp_print_footer_scripts', 0],
                ['requireCompatScript', 'wp_print_scripts', 0],
            ]);
        }
    }
}
