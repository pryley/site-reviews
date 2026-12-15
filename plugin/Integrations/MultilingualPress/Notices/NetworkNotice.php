<?php

namespace GeminiLabs\SiteReviews\Integrations\MultilingualPress\Notices;

use GeminiLabs\SiteReviews\Notices\AbstractNotice;

class NetworkNotice extends AbstractNotice
{
    public function isRelevant(): bool
    {
        return is_plugin_active_for_network(glsr()->basename);
    }

    public function path(): string
    {
        return "integrations/multilingualpress/notices/{$this->key()}";
    }

    protected function isDismissible(): bool
    {
        return false;
    }

    protected function isNoticeScreen(): bool
    {
        if (!parent::isNoticeScreen()) {
            return false;
        }
        if (!str_ends_with(glsr_current_screen()->id, 'glsr-settings')) {
            return false;
        }
        return true;
    }
}
