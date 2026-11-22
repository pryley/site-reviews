<?php

namespace GeminiLabs\SiteReviews\Database;

use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Helpers\Str;

class Meta
{
    protected string $type = '';

    public function __construct(string $type = '')
    {
        if (in_array($type, ['post', 'term', 'user'])) {
            $this->type = $type;
        }
    }

    /**
     * @param mixed $objectId
     * @param mixed $value
     */
    public function add($objectId, string $metaKey, $value, bool $unique = false): bool
    {
        $result = add_metadata($this->type, $this->objectId($objectId), $metaKey,
            wp_slash($value), // expects slashed data
            $unique
        );
        return false !== $result;
    }

    /**
     * @param mixed $objectId
     * @param mixed $value
     */
    public function addPrefixed($objectId, string $metaKey, $value, bool $unique = false): bool
    {
        return $this->add($objectId, $this->prefixed($metaKey), $value, $unique);
    }

    /**
     * @param mixed $objectId
     */
    public function all($objectId): array
    {
        return Arr::consolidate(get_metadata($this->type, $this->objectId($objectId)));
    }

    /**
     * @param mixed $objectId
     */
    public function delete($objectId, string $metaKey): bool
    {
        return delete_metadata($this->type, $this->objectId($objectId), $metaKey);
    }

    /**
     * @param mixed $objectId
     */
    public function deletePrefixed($objectId, string $metaKey): bool
    {
        return $this->delete($objectId, $this->prefixed($metaKey));
    }

    /**
     * @param mixed $objectId
     */
    public function exists($objectId, string $metaKey): bool
    {
        return metadata_exists($this->type, $this->objectId($objectId), $metaKey);
    }

    /**
     * @param mixed $objectId
     */
    public function existsPrefixed($objectId, string $metaKey): bool
    {
        return $this->exists($objectId, $this->prefixed($metaKey));
    }

    /**
     * @param mixed $objectId
     *
     * @return mixed
     */
    public function get($objectId, string $metaKey, string $cast = '')
    {
        $value = get_metadata($this->type, $this->objectId($objectId), $metaKey, true);
        if (is_string($value)) {
            $value = trim($value);
        }
        return Cast::to($cast, $value);
    }

    /**
     * @param mixed $objectId
     *
     * @return mixed
     */
    public function getPrefixed($objectId, string $metaKey, string $cast = '')
    {
        return $this->get($objectId, $this->prefixed($metaKey), $cast);
    }

    /**
     * @param mixed $objectId
     * @param mixed $value
     */
    public function set($objectId, string $metaKey, $value): bool
    {
        $result = update_metadata($this->type, $this->objectId($objectId), $metaKey,
            wp_slash($value) // expects slashed data
        );
        return false !== $result;
    }

    /**
     * @param mixed $objectId
     * @param mixed $value
     */
    public function setPrefixed($objectId, string $metaKey, $value): bool
    {
        return $this->set($objectId, $this->prefixed($metaKey), $value);
    }

    /**
     * @param mixed $objectId
     */
    protected function objectId($objectId): int
    {
        if (!is_numeric($objectId) && is_string($objectId)) {
            return 0; // skip our placeholder values
        }
        if ('post' === $this->type) {
            return Helper::getPostId($objectId);
        }
        if ('term' === $this->type) {
            return $objectId instanceof \WP_Term ? $objectId->term_id : Cast::toInt($objectId);
        }
        if ('user' === $this->type) {
            return Helper::getUserId($objectId);
        }
        return 0;
    }

    protected function prefixed(string $metaKey): string
    {
        return Str::prefix($metaKey, '_');
    }
}
