<?php

namespace GeminiLabs\SiteReviews\Commands\Tools;

use GeminiLabs\SiteReviews\Commands\AbstractCommand;
use GeminiLabs\SiteReviews\Database\Tables;
use GeminiLabs\SiteReviews\Modules\Html\Builder;
use GeminiLabs\SiteReviews\Modules\Migrate;
use GeminiLabs\SiteReviews\Modules\Notice;
use GeminiLabs\SiteReviews\Modules\Queue;
use GeminiLabs\SiteReviews\Request;

class MigratePlugin extends AbstractCommand
{
    public bool $runAll = false;

    public function __construct(Request $request)
    {
        $this->runAll = wp_validate_boolean($request->get('all', 0));
    }

    public function handle(): void
    {
        if (!glsr()->hasPermission('settings')) {
            glsr(Notice::class)->clear()->addError(
                _x('You do not have permission to migrate the plugin.', 'admin-text', 'site-reviews'),
            );
            $this->fail();
            return;
        }
        glsr(Queue::class)->cancelAll('queue/migration');
        $link = glsr(Builder::class)->a([
            'href' => esc_url(wp_get_referer() ?: glsr_admin_url('tools', 'general')), // the page the request came from, else Tools > General
            'text' => _x('reload', '(admin-text) e.g. please reload the page', 'site-reviews'),
        ]);
        if ($this->runAll) {
            glsr(Tables::class)->dropForeignConstraints();
            glsr(Migrate::class)->runAll();
            glsr(Notice::class)->clear()->addSuccess(sprintf(
                /* translators: %s: link to reload the page */
                _x('All plugin migrations have been run successfully, please %s the page.', 'admin-text', 'site-reviews'),
                $link
            ));
        } else {
            glsr(Migrate::class)->run();
            glsr(Notice::class)->clear()->addSuccess(sprintf(
                /* translators: %s: link to reload the page */
                _x('The plugin has been migrated sucessfully, please %s the page.', 'admin-text', 'site-reviews'),
                $link
            ));
        }
    }

    public function response(): array
    {
        return [
            'notices' => glsr(Notice::class)->get(),
        ];
    }
}
