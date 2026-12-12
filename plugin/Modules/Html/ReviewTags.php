<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Defaults\ReviewTagDefaults;
use GeminiLabs\SiteReviews\Defaults\ReviewTagsDefaults;
use GeminiLabs\SiteReviews\Helpers\Cast;

class ReviewTags
{
    /** @var bool if contextNames() is building its mock review */
    protected static bool $isBuilding = false;

    public function all(): array
    {
        $cached = glsr()->retrieveAs('array', 'review_tags', []);
        if (!empty($cached)) {
            return $cached;
        }
        $tags = glsr(ReviewTagsDefaults::class)->defaults();
        $undescribed = glsr(ReviewTagDefaults::class)->defaults();
        foreach ($this->contextNames() as $name) {
            $tags[$name] ??= $undescribed;
        }
        ksort($tags);
        glsr()->store('review_tags', $tags);
        return $tags;
    }

    /**
     * The tags that can be used in a review layout builder.
     */
    public function displayable(): array
    {
        return array_filter($this->all(), fn ($tag) => Cast::toBool($tag['display']));
    }

    /**
     * The tags that can be used in a review template editor.
     */
    public function insertable(): array
    {
        return array_filter($this->all(), fn ($tag) => Cast::toBool($tag['insert']));
    }

    /**
     * The insertable tags of a group: "default" or "other".
     */
    public function group(string $group): array
    {
        return array_filter($this->insertable(), fn ($tag) => $group === $tag['group']);
    }

    /**
     * Every reserved tag name (a custom field can't use one).
     */
    public function names(): array
    {
        return array_keys($this->all());
    }

    /**
     * The tag names in the context of a built review.
     */
    protected function contextNames(): array
    {
        if (static::$isBuilding) {
            return array_keys(glsr(ReviewTagsDefaults::class)->defaults());
        }
        try {
            static::$isBuilding = true;
            return array_keys(glsr_get_review(0)->build()->context);
        } finally {
            static::$isBuilding = false;
        }
    }
}
