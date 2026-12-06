<?php

namespace GeminiLabs\SiteReviews\Integrations\MultilingualPress\Controllers;

use GeminiLabs\SiteReviews\Controllers\AbstractController;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\MetaboxFields\AssignedPostsField;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\MetaboxFields\AssignedTermsField;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\MetaboxFields\AssignedUsersField;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\Notices\NetworkNotice;
use GeminiLabs\SiteReviews\Integrations\MultilingualPress\SyncState;
use Inpsyde\MultilingualPress\Core\PostTypeRepository;
use Inpsyde\MultilingualPress\Core\TaxonomyRepository;
use Inpsyde\MultilingualPress\TranslationUi\Post;

class Controller extends AbstractController
{
    /**
     * @filter site-reviews/enqueue/admin/inline-styles
     */
    public function filterAdminInlineCss(string $css): string
    {
        $custom = [];
        if ($this->isEditor()) {
            $custom[] = '.mlp-translation-metabox[data-post-type^="site-review"]{margin:9px 0 0}';
        }
        if ($this->isListTable()) {
            $custom[] = 'td.column-translations{align-items:center;display:flex;flex-wrap:wrap;gap:1em}';
            $custom[] = 'td.column-translations .mlp-table-list-relations-divide{display:none!important}';
            $custom[] = 'td.column-translations .mlp-site-flag-icon{margin-right:0}';
        }
        return $css.implode('', $custom);
    }

    /**
     * @filter multilingualpress.force_create_post_relations
     */
    public function filterForceCreateRelations(bool $force): bool
    {
        if (!$this->isEditor()) {
            return $force;
        }
        return true;
    }

    /**
     * @filter multilingualpress.copy_content_is_checked
     *
     * @filter-location \Inpsyde\MultilingualPress\TranslationUi\Post\Field\CopyContent
     */
    public function filterContentIsChecked(bool $isChecked): bool
    {
        global $pagenow;
        if ('post-new.php' !== $pagenow) {
            return $isChecked;
        }
        if (!$this->isEditor()) {
            return $isChecked;
        }
        return true;
    }

    /**
     * @filter gettext_multilingualpress
     */
    public function filterGettext(string $translation, string $single): string
    {
        if (!$this->isReviewEditor()) {
            return $translation;
        }
        $translations = [
            'Overwrites content on translated post with the content of source post.' => _x('Overwrite the content of the translated review with the content of the source review.', 'multilingualpress text (admin-text)', 'site-reviews'),
            'Post Slug:' => _x('Review Slug:', 'multilingualpress text (admin-text)', 'site-reviews'),
            'Post Status:' => _x('Review Status:', 'multilingualpress text (admin-text)', 'site-reviews'),
            'Post Title:' => _x('Review Title:', 'multilingualpress text (admin-text)', 'site-reviews'),
        ];
        if (array_key_exists($single, $translations)) {
            return $translations[$single];
        }
        return $translation;
    }

    /**
     * @filter multilingualpress.post_translation_metabox_tabs
     *
     * @filter-location \Inpsyde\MultilingualPress\TranslationUi\Post\Metabox
     */
    public function filterMetaboxTabs(array $tabs, Post\RelationshipContext $context): array
    {
        if (glsr()->post_type !== $context->sourcePost()->post_type) {
            return $tabs;
        }
        foreach ($tabs as $index => $tab) {
            if (Post\MetaboxFields::TAB_TAXONOMIES !== $tab->id()) {
                continue;
            }
            $tabs[$index] = new Post\MetaboxTab( // overwrite Taxonomies tab
                'tab-'.glsr()->id,
                glsr()->name,
                new Post\MetaboxField(
                    AssignedPostsField::FIELD_COPY_ASSIGNED_POSTS,
                    new AssignedPostsField(),
                    [AssignedPostsField::class, 'sanitize']
                ),
                new Post\MetaboxField(
                    AssignedUsersField::FIELD_COPY_ASSIGNED_USERS,
                    new AssignedUsersField(),
                    [AssignedUsersField::class, 'sanitize']
                ),
                new Post\MetaboxField(
                    AssignedTermsField::FIELD_COPY_ASSIGNED_TERMS,
                    new AssignedTermsField(),
                    [AssignedTermsField::class, 'sanitize']
                ),
            );
        }
        return $tabs;
    }

    /**
     * @filter site-reviews/notices
     */
    public function filterNotices(array $notices): array
    {
        $notices[] = NetworkNotice::class;
        return $notices;
    }

    /**
     * @param mixed $notifications
     *
     * @return mixed
     *
     * @filter site-reviews/option/general/notifications
     */
    public function filterNotificationsOption($notifications)
    {
        if (glsr(SyncState::class)->isActive()) {
            return []; // only the original review sends notifications
        }
        return $notifications;
    }

    /**
     * @filter multilingualpress.translation_ui_post_statuses
     *
     * @filter-location \Inpsyde\MultilingualPress\TranslationUi\Post\Field\Status
     */
    public function filterPostStatuses(array $statuses): array
    {
        if ($this->isReviewEditor()) {
            $statuses = ['draft', 'pending', 'publish'];
        }
        return $statuses;
    }

    /**
     * @filter site-reviews/setting-form/config
     */
    public function filterSettingForm(array $config): array
    {
        unset($config['settings.general.multilingual']);
        return $config;
    }

    /**
     * Report every review post type as supported, so none waits on a save of MultilingualPress's settings.
     * Settings > Post Types hides them (Hooks::onPluginsLoaded).
     *
     * @filter multilingualpress.supported_post_types
     *
     * @filter-location \Inpsyde\MultilingualPress\Core\PostTypeRepository
     */
    public function filterSupportedPostTypes(array $types): array
    {
        foreach (get_post_types(['show_in_menu' => true]) as $type) {
            if (str_starts_with($type, glsr()->post_type)) {
                $types[$type] = [
                    PostTypeRepository::FIELD_ACTIVE => true,
                    PostTypeRepository::FIELD_PERMALINK => false,
                ];
            }
        }
        return $types;
    }

    /**
     * Report the review category as supported, as filterSupportedPostTypes does the review post types.
     *
     * @filter multilingualpress.supported_taxonomies
     *
     * @filter-location \Inpsyde\MultilingualPress\Core\TaxonomyRepository
     */
    public function filterSupportedTaxonomies(array $taxonomies): array
    {
        $taxonomies[glsr()->taxonomy] = [
            TaxonomyRepository::FIELD_ACTIVE => true,
            TaxonomyRepository::FIELD_SKIN => '',
        ];
        return $taxonomies;
    }

    /**
     * @filter multilingualpress.copy_taxonomies_is_checked
     *
     * @filter-location \Inpsyde\MultilingualPress\TranslationUi\Post\Field\CopyTaxonomies
     */
    public function filterTaxonomiesIsChecked(bool $isChecked): bool
    {
        if ($this->isReviewEditor()) {
            return true;
        }
        return $isChecked;
    }
}
