<?php

namespace GeminiLabs\SiteReviews\Hooks;

use GeminiLabs\SiteReviews\Controllers\EditorController;

class EditorHooks extends AbstractHooks
{
    public function run(): void
    {
        $this->hook(EditorController::class, [
            ['filterEditorSettings', 'wp_editor_settings'],
            ['filterEditorTextarea', 'the_editor'],
            ['filterEditPostContent', 'edit_post_content', 10, 2],
            ['filterEditPostTitle', 'edit_post_title', 10, 2],
            ['filterIsProtectedMeta', 'is_protected_meta', 10, 3],
            ['filterRevisionField', '_wp_post_revision_field_post_content', 10, 4],
            ['filterRevisionField', '_wp_post_revision_field_post_title', 10, 4],
            ['filterUpdateMessages', 'post_updated_messages'],
            ['renderReviewNotice', 'edit_form_top'],
        ]);
    }
}
