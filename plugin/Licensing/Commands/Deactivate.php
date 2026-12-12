<?php

namespace GeminiLabs\SiteReviews\Licensing\Commands;

use GeminiLabs\SiteReviews\Database\OptionManager;
use GeminiLabs\SiteReviews\Licensing\LicenseRow;
use GeminiLabs\SiteReviews\Licensing\LicenseServer;
use GeminiLabs\SiteReviews\Request;

/**
 * The "Deactivate" and "Delete" buttons of the License Key row.
 */
class Deactivate extends AbstractCommand
{
    public bool $delete;

    public function __construct(Request $request)
    {
        $this->delete = wp_validate_boolean($request->get('delete', false));
    }

    public function handle(): void
    {
        if (!$this->canManage()) {
            return;
        }
        $license = glsr(LicenseRow::class);
        $key = $license->savedKey();
        if ('' === $key) {
            $this->refuse('license_missing', _x('No license key is saved.', 'admin-text', 'site-reviews'), [], 400, 'warning');
            return;
        }
        if (!$this->delete) {
            glsr(LicenseServer::class)->deactivate(static::ADDON_ID, $key);
        }
        $license->flush();
        if ($this->delete) {
            glsr(OptionManager::class)->set('settings.licenses.'.static::ADDON_ID, '');
        }
        $this->pass();
    }
}
