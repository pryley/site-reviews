<?php

namespace GeminiLabs\SiteReviews\Integrations\MultilingualPress;

/**
 * Tracks if a review is being copied or synced to another site.
 */
class SyncState
{
    protected static int $depth = 0; // shared by every instance

    /**
     * Run the callback as a sync and return what it returns.
     *
     * @return mixed
     */
    public function during(callable $callback)
    {
        ++static::$depth;
        try {
            return $callback();
        } finally {
            --static::$depth;
        }
    }

    public function isActive(): bool
    {
        return static::$depth > 0;
    }
}
