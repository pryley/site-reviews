<?php

namespace GeminiLabs\SiteReviews\Controllers;

use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Post;
use GeminiLabs\SiteReviews\Database\PostMeta;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Review;

class PrivacyController extends AbstractController
{
    protected $itemsRemoved;
    protected $itemsRetained;
    protected $messages;
    protected $perPage;

    public function __construct()
    {
        $this->itemsRemoved = false;
        $this->itemsRetained = false;
        $this->messages = [];
        $this->perPage = 100;
        if (!glsr()->filterBool('personal-data/erase-all', true)) {
            $this->itemsRetained = true;
            $this->messages[] = _x('The email and associated name and IP address has been removed from all reviews, but the reviews themselves were not removed.', 'admin-text', 'site-reviews');
        }
    }

    /**
     * @see filterPersonalDataErasers
     */
    public function erasePersonalDataCallback(string $email): array
    {
        // An erased review no longer matches the email, so each batch is the first page of what is left.
        $reviews = $this->reviews($email, 1);
        $erased = array_filter(array_map([$this, 'erasePersonalData'], $reviews));
        return [
            'done' => count($reviews) < $this->perPage || empty($erased),
            'items_removed' => $this->itemsRemoved,
            'items_retained' => $this->itemsRetained,
            'messages' => $this->messages,
        ];
    }

    /**
     * @see filterPersonalDataExporters
     */
    public function exportPersonalDataCallback(string $email, int $page = 1): array
    {
        $reviews = $this->reviews($email, $page);
        $data = array_map([$this, 'exportPersonalData'], $reviews);
        return [
            'data' => $data,
            'done' => count($reviews) < $this->perPage,
        ];
    }

    /**
     * @filter wp_privacy_personal_data_erasers
     */
    public function filterPersonalDataErasers(array $erasers): array
    {
        $erasers[glsr()->id] = [
            'callback' => [$this, 'erasePersonalDataCallback'],
            'eraser_friendly_name' => glsr()->name,
        ];
        return $erasers;
    }

    /**
     * @filter wp_privacy_personal_data_exporters
     */
    public function filterPersonalDataExporters(array $exporters): array
    {
        $exporters[glsr()->id] = [
            'callback' => [$this, 'exportPersonalDataCallback'],
            'exporter_friendly_name' => glsr()->name,
        ];
        return $exporters;
    }

    /**
     * @action admin_init
     */
    public function privacyPolicyContent(): void
    {
        $content = glsr()->build('partials/privacy-policy');
        wp_add_privacy_policy_content(glsr()->name, wp_kses_post($content));
    }

    protected function erasePersonalData(Review $review): bool
    {
        glsr()->action('personal-data/erase', $review, $this->itemsRetained);
        if (!$this->itemsRetained) {
            $isErased = glsr(Post::class)->delete($review->ID);
        } else {
            glsr(ReviewManager::class)->deleteRevisions($review->ID);
            $isErased = 0 < glsr(ReviewManager::class)->updateRating($review->ID, [
                'email' => '',
                'ip_address' => '',
                'name' => '',
            ]);
            glsr(PostMeta::class)->delete($review->ID, '_geolocation');
            glsr(PostMeta::class)->delete($review->ID, '_submitted');
            glsr(PostMeta::class)->delete($review->ID, '_submitted_hash');
            glsr(Database::class)->delete('stats', [
                'rating_id' => $review->rating_id,
            ]);
        }
        $this->itemsRemoved = $this->itemsRemoved || $isErased;
        return $isErased;
    }

    protected function exportPersonalData(Review $review): array
    {
        $data = [];
        $fields = [ // order is intentional
            'title' => _x('Review Title', 'admin-text', 'site-reviews'),
            'content' => _x('Review Content', 'admin-text', 'site-reviews'),
            'name' => _x('Name', 'admin-text', 'site-reviews'),
            'email' => _x('Email', 'admin-text', 'site-reviews'),
            'ip_address' => _x('IP Address', 'admin-text', 'site-reviews'),
            'terms' => _x('Terms Accepted', 'admin-text', 'site-reviews'),
        ];
        foreach ($fields as $field => $name) {
            if ($value = $review->$field) {
                if ('terms' === $field && Cast::toBool($value)) {
                    $value = $review->date;
                }
                $data[] = ['name' => $name, 'value' => $value];
            }
        }
        return [
            'data' => glsr()->filterArray('personal-data/export', $data, $review),
            'group_id' => glsr()->id,
            'group_label' => _x('Reviews', 'admin-text', 'site-reviews'),
            'item_id' => glsr()->post_type."-{$review->ID}",
        ];
    }

    protected function reviews(string $email, int $page): array
    {
        $sql = glsr(Query::class)->sql("
            SELECT r.review_id
            FROM table|ratings AS r
            INNER JOIN table|posts AS p ON (p.ID = r.review_id)
            WHERE r.email = %s AND p.post_type = %s
            ORDER BY r.review_id ASC
            LIMIT %d OFFSET %d
        ", $email, glsr()->post_type, $this->perPage, ($page - 1) * $this->perPage);
        $reviewIds = glsr(Database::class)->dbGetCol($sql);
        return empty($reviewIds) ? [] : glsr(Query::class)->reviews(['order' => 'asc', 'orderby' => 'id'], $reviewIds);
    }
}
