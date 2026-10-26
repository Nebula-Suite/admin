<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Menu;

use Magento\Framework\App\CacheInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Menu\SidebarCache;

class SidebarCacheTest extends TestCase
{
    /**
     * The tag is spelled out rather than read from the block constant, because the
     * block saves under that literal string and a test that reads the same constant
     * the code reads would pass after someone changed both.
     */
    public function testItCleansTheTagTheMenuBlockSavesUnder(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->once())
            ->method('clean')
            ->with(['BACKEND_MAINMENU']);

        (new SidebarCache($cache))->clean();
    }
}
