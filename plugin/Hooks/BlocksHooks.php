<?php

namespace GeminiLabs\SiteReviews\Hooks;

use GeminiLabs\SiteReviews\Controllers\BlocksController;

class BlocksHooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(BlocksController::class, [
            ['enqueueBlockAssets', 'enqueue_block_assets'],
            ['enqueueBlockEditorAssets', 'enqueue_block_editor_assets'],
            ['filterAllowedBlockTypes', 'allowed_block_types_all', 10, 2],
            ['filterBlockCategories', 'block_categories_all'],
            ['filterBlockGeneratedClassname', 'block_default_classname', 10, 2],
            ['filterUseBlockEditor', 'use_block_editor_for_post_type', 10, 2],
            ['registerBlocks', 'init'],
            ['removeLegacyWidgets', 'widget_types_to_hide_from_legacy_widget_block'],
        ]);
    }
}
