<?php

namespace Inpsyde\MultilingualPress\Framework;

/**
 * A stand-in for the MultilingualPress trait that SettingsCopier uses.
 */
trait SwitchSiteTrait
{
    protected function maybeRestoreSite(int $originalSiteId): bool
    {
        return $originalSiteId < 0 ? false : restore_current_blog();
    }

    protected function maybeSwitchSite(int $remoteSiteId): int
    {
        $currentSiteId = get_current_blog_id();
        if ($currentSiteId === $remoteSiteId) {
            return -1;
        }
        switch_to_blog($remoteSiteId);
        return $currentSiteId;
    }
}
