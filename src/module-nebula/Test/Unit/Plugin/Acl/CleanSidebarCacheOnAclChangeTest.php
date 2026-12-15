<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin\Acl;

use Magento\Framework\Acl\Data\CacheInterface as AclDataCache;
use Magento\Framework\App\CacheInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Menu\SidebarCache;
use Nebula\Core\Plugin\Acl\CleanSidebarCacheOnAclChange;

class CleanSidebarCacheOnAclChangeTest extends TestCase
{
    public function testCleaningTheAclCacheAlsoDropsTheRenderedSidebar(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->once())->method('clean')->with(['BACKEND_MAINMENU']);

        $plugin = new CleanSidebarCacheOnAclChange(new SidebarCache($cache));

        $this->assertTrue($plugin->afterClean($this->createStub(AclDataCache::class), true));
    }
}
