<?php

namespace GeminiLabs\SiteReviews\Commands\Import;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Database;
use GeminiLabs\SiteReviews\Database\Query;
use GeminiLabs\SiteReviews\Database\ReviewManager;
use GeminiLabs\SiteReviews\Defaults\RatingDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Modules\Avatars\InitialsAvatar;
use GeminiLabs\SiteReviews\Modules\Migrate;

class ImportRatings extends AbstractCommand
{
    public const PER_PAGE = 250;

    public function handle(): void
    {
        $this->import();
        $this->cleanup();
        $this->pass();
    }

    protected function cleanup(): void
    {
        delete_post_meta_by_key(glsr()->export_key);
        glsr(Migrate::class)->reset();
    }

    protected function import(): void
    {
        $page = 0;
        while (true) {
            $values = glsr(Query::class)->import([
                'page' => $page,
                'per_page' => static::PER_PAGE,
            ]);
            if (empty($values)) {
                break;
            }
            $this->importRatings($values);
            $this->importAssignedPosts($values);
            $this->importAssignedUsers($values);
            // the migration imports the term assignments
            ++$page;
        }
    }

    protected function importAssignedPosts(array $values): void
    {
        if ($values = $this->prepareAssignedValues($values, 'post')) {
            glsr(Database::class)->insertBulk('assigned_posts', $values, [
                'rating_id',
                'post_id',
                'is_published',
            ]);
        }
    }

    protected function importAssignedUsers(array $values): void
    {
        if ($values = $this->prepareAssignedValues($values, 'user')) {
            glsr(Database::class)->insertBulk('assigned_users', $values, [
                'rating_id',
                'user_id',
            ]);
        }
    }

    protected function importRatings(array $values): void
    {
        array_walk($values, [$this, 'prepareRating']);
        $fields = array_keys(glsr(RatingDefaults::class)->unguardedDefaults());
        glsr(Database::class)->insertBulk('ratings', $values, $fields);
    }

    protected function prepareAssignedValues(array $results, string $key): array
    {
        $assignedKey = $key.'_id';
        $values = [];
        foreach ($results as $result) {
            $meta = maybe_unserialize($result['meta_value']);
            if (!$assignedIds = Arr::uniqueInt(Arr::getAs('array', $meta, "{$key}_ids"))) {
                continue;
            }
            foreach ($assignedIds as $assignedId) {
                $value = [
                    'rating_id' => Arr::getAs('int', $meta, 'ID'),
                    $assignedKey => $assignedId,
                ];
                if ('post' === $key) {
                    $value['is_published'] = glsr(ReviewManager::class)->isPublishedPost($assignedId);
                }
                $values[] = $value;
            }
        }
        return $values;
    }

    protected function prepareRating(array &$result): void
    {
        $values = maybe_unserialize($result['meta_value']);
        $values['review_id'] = $result['post_id'];
        $result = glsr(RatingDefaults::class)->unguardedRestrict($values);
        if (glsr(InitialsAvatar::class)->isGeneratedUrl($result['avatar'])) {
            $result['avatar'] = ''; // discard locally generated avatar SVG URLs
        }
    }
}
