<?php

namespace GeminiLabs\SiteReviews\Modules;

use GeminiLabs\SiteReviews\Notices\AbstractNotice;

/**
 * The notices of the plugin and addons on the admin pages.
 */
class AdminNotices
{
    /**
     * The notice with the key.
     */
    public function find(string $key): ?AbstractNotice
    {
        foreach ($this->noticeClasses() as $class) {
            $notice = glsr($class);
            if ($key === $notice->key()) {
                return $notice;
            }
        }
        return null;
    }

    public function render(): void
    {
        $taken = [];
        foreach ($this->eligible() as $notice) {
            $type = $notice->type();
            if (in_array($type, $taken) || !$notice->isRelevant()) {
                continue;
            }
            if (in_array($type, ['banner', 'popup'])) {
                $taken[] = $type; // only one of each
            }
            $notice->render();
        }
    }

    /**
     * The notices the user may see on the screen, sorted by priority then by key.
     *
     * @return AbstractNotice[]
     */
    protected function eligible(): array
    {
        $notices = array_map(fn ($class) => glsr($class), $this->noticeClasses());
        $notices = array_filter($notices, fn ($notice) => $notice->isEligible());
        usort($notices, fn ($a, $b) => [$a->priority(), $a->key()] <=> [$b->priority(), $b->key()]);
        return $notices;
    }

    /**
     * The notice classes of the plugin and addons.
     *
     * @return class-string<AbstractNotice>[]
     */
    protected function noticeClasses(): array
    {
        $notices = [];
        try {
            $iterator = new \DirectoryIterator(glsr()->path('plugin/Notices'));
            foreach ($iterator as $fileinfo) {
                if (!$fileinfo->isFile()) {
                    continue;
                }
                $notice = 'GeminiLabs\SiteReviews\Notices\\'.$fileinfo->getBasename('.php');
                $reflection = new \ReflectionClass($notice);
                if ($reflection->isInstantiable()) {
                    $notices[] = $reflection->getName();
                }
            }
        } catch (\Throwable $e) {
            glsr_log()->error($e->getMessage());
        }
        return glsr()->filterArray('notices', $notices);
    }
}
