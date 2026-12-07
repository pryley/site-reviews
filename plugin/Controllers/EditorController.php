<?php

namespace GeminiLabs\SiteReviews\Controllers;

use GeminiLabs\SiteReviews\Controllers\ListTableColumns\ColumnValueType;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Defaults\UpdatedMessageDefaults;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Modules\Html\Template;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Request;
use GeminiLabs\SiteReviews\Review;

class EditorController extends AbstractController
{
    /**
     * @filter wp_editor_settings
     */
    public function filterEditorSettings(array $settings): array
    {
        if ($this->isReviewEditor()) {
            $settings = [
                'editor_height' => 300, // editor-expand needs an inline height
                'media_buttons' => false,
                'quicktags' => false,
                'tinymce' => false,
            ];
        }
        return $settings;
    }

    /**
     * Modify the WP_Editor html to allow autosizing without breaking the `editor-expand` script.
     *
     * @filter the_editor
     */
    public function filterEditorTextarea(?string $output): string
    {
        $output = (string) $output;
        if ($this->isReviewEditor()) {
            $output = str_replace('<textarea', '<div id="ed_toolbar"></div><textarea', $output);
        }
        return $output;
    }

    /**
     * The content of a review, decoded for the textarea.
     *
     * @filter edit_post_content
     */
    public function filterEditPostContent(string $content, int $postId): string
    {
        if (glsr()->post_type !== get_post_type($postId) || user_can_richedit()) {
            return $content;
        }
        return Text::decode($content);
    }

    /**
     * The title of a review, decoded for the editor.
     * 
     * @filter edit_post_title
     */
    public function filterEditPostTitle(string $title, int $postId): string
    {
        if (glsr()->post_type !== get_post_type($postId)) {
            return $title;
        }
        return Text::decode($title);
    }

    /**
     * @filter is_protected_meta
     */
    public function filterIsProtectedMeta(bool $protected, string $metaKey, ?string $metaType): bool
    {
        if ('post' === $metaType && Str::startsWith((string) $metaKey, ['_custom_', '_'.glsr()->prefix])) {
            if ('delete-meta' === filter_input(\INPUT_POST, 'action')) {
                return false; // allow delete but not update
            }
            if (in_array(filter_input(\INPUT_POST, 'action'), ['add-meta', 'editpost'], true)) {
                return $protected; // don't save from the Custom Fields metabox
            }
            if (glsr()->post_type === get_post_type()) {
                return false; // display the field in the Custom Fields metabox
            }
        }
        return $protected;
    }

    /**
     * The title or content of a review, decoded for the revisions screen.
     *
     * @param mixed $value
     *
     * @filter _wp_post_revision_field_post_content
     * @filter _wp_post_revision_field_post_title
     */
    public function filterRevisionField($value, string $field, \WP_Post $revision, string $type): string
    {
        $value = (string) $value;
        if (glsr()->post_type !== get_post_type($revision->post_parent)) {
            return $value;
        }
        return Text::decode($value);
    }

    /**
     * @param array[] $messages
     *
     * @filter post_updated_messages
     */
    public function filterUpdateMessages(array $messages): array
    {
        $post = get_post();
        if (!$post instanceof \WP_Post) {
            return $messages;
        }
        $strings = glsr(UpdatedMessageDefaults::class)->defaults();
        $restored = false;
        $revisionId = intval(filter_input(\INPUT_GET, 'revision'));
        if ($revisionTitle = wp_post_revision_title($revisionId, false)) {
            $restored = sprintf($strings['restored'], $revisionTitle);
        }
        $scheduled_date = date_i18n('M j, Y @ H:i', strtotime($post->post_date));
        $messages[glsr()->post_type] = [
            1 => $strings['updated'],
            4 => $strings['updated'],
            5 => $restored,
            6 => $strings['published'],
            7 => $strings['saved'],
            8 => $strings['submitted'],
            9 => sprintf($strings['scheduled'], "<strong>{$scheduled_date}</strong>"),
            10 => $strings['draft_updated'],
            50 => $strings['approved'],
            51 => $strings['unapproved'],
            52 => $strings['reverted'],
        ];
        return $messages;
    }

    /**
     * @action edit_form_top
     */
    public function renderReviewNotice(\WP_Post $post): void
    {
        if (!$this->isReviewEditor()) {
            return;
        }
        if (Review::isReview($post) && !Review::isEditable($post)) {
            $review = glsr(ReviewManager::class)->get($post->ID);
            glsr(Notice::class)->addWarning(sprintf(
                /* translators: %s: the review type */
                _x('Publicly responding to third-party %s reviews is disabled.', 'admin-text', 'site-reviews'),
                $review->type()
            ));
            glsr(Template::class)->render('partials/editor/notice', [
                'context' => [
                    'notices' => glsr(Notice::class)->get(),
                ],
            ]);
        }
    }
}
