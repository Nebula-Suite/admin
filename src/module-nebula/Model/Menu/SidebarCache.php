<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Menu;

use Magento\Backend\Block\Menu as MenuBlock;
use Magento\Framework\App\CacheInterface;

/**
 * Drop the rendered sidebar from the block cache.
 *
 * The sidebar decides what to show at render time, but the block it extends caches
 * its HTML for a day (\Magento\Backend\Block\Menu::getCacheLifetime) under the
 * BACKEND_MAINMENU tag, and nothing in Magento has ever cleaned that tag. Without a
 * clean, switching a feature off or narrowing a role leaves the old sidebar standing
 * until an unrelated flush, and only on the pages that user happened to visit first.
 */
class SidebarCache
{
    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    public function clean(): void
    {
        $this->cache->clean([MenuBlock::CACHE_TAGS]);
    }
}
