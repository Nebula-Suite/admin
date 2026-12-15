<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model\UrlRewrite;

use Magento\Store\Api\StoreRepositoryInterface;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\Collection;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;
use Nebula\LandingPage\Model\UrlRewrite\RewriteSync;
use Nebula\LandingPage\Model\UrlRewrite\StoreViewRewrites;

/**
 * A store view created after a page was saved must get that page's rewrite, or the page 404s there.
 */
class StoreViewRewritesTest extends TestCase
{
    /**
     * @param LandingPageInterface[] $pages
     */
    private function build(array $pages, RewriteSync $sync, array $storeIds = []): StoreViewRewrites
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator($pages));

        $factory = $this->createMock(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $stores = [];
        foreach ($storeIds as $id) {
            $store = $this->createMock(\Magento\Store\Api\Data\StoreInterface::class);
            $store->method('getId')->willReturn($id);
            $stores[] = $store;
        }
        $repository = $this->createMock(StoreRepositoryInterface::class);
        $repository->method('getList')->willReturn($stores);

        return new StoreViewRewrites($factory, $repository, $sync);
    }

    private function page(array $storeIds): LandingPageInterface
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getStoreIds')->willReturn($storeIds);

        return $page;
    }

    public function testAllStoreViewsPagesGetARewriteInTheNewView(): void
    {
        $sync = $this->createMock(RewriteSync::class);
        $sync->expects(self::once())->method('syncStoreView')->with(self::anything(), 5)->willReturn(true);

        self::assertSame(1, $this->build([$this->page([0])], $sync)->write(5));
    }

    public function testAPageAssignedToOtherViewsOnlyIsLeftAlone(): void
    {
        $sync = $this->createMock(RewriteSync::class);
        $sync->expects(self::never())->method('syncStoreView');

        self::assertSame(0, $this->build([$this->page([2])], $sync)->write(5));
    }

    public function testASkippedPageIsNotCounted(): void
    {
        $sync = $this->createMock(RewriteSync::class);
        $sync->method('syncStoreView')->willReturn(false);

        self::assertSame(0, $this->build([$this->page([0])], $sync)->write(5));
    }

    public function testTheBackfillCoversEveryStoreViewButTheAdminScope(): void
    {
        $sync = $this->createMock(RewriteSync::class);
        $sync->expects(self::exactly(2))->method('syncStoreView')->willReturn(true);

        self::assertSame(2, $this->build([$this->page([0])], $sync, [0, 1, 2])->writeAll());
    }
}
