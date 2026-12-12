<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Model\Cache;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Indexer\CacheContext;
use Magento\Framework\Indexer\CacheContextFactory;
use Nebula\ProductLabel\Model\Cache\LabelCacheCleaner;
use Nebula\ProductLabel\Model\Storefront\ActiveLabels;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class LabelCacheCleanerTest extends TestCase
{
    private CacheInterface&MockObject $cache;

    private LabelCacheCleaner $cleaner;

    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheInterface::class);
        $factory = $this->createStub(CacheContextFactory::class);
        $factory->method('create')->willReturnCallback(fn (): CacheContext => new CacheContext());

        $this->cleaner = new LabelCacheCleaner($this->cache, $factory, $this->createStub(ManagerInterface::class));
    }

    public function testRemovesTheActiveLabelsEntryByIdBesidesTheTagClean(): void
    {
        $this->cache->expects($this->once())->method('clean');
        $this->cache->expects($this->once())->method('remove')->with(ActiveLabels::CACHE_ID);

        $this->cleaner->clean(false, []);
    }

    public function testRemovesTheEntryForAnAutomaticLabelToo(): void
    {
        $this->cache->expects($this->once())->method('remove')->with(ActiveLabels::CACHE_ID);

        $this->cleaner->clean(true, [1, 2]);
    }
}
