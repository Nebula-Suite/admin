<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Merchandiser\Model\Search\ProductFinder;
use Nebula\Merchandiser\Model\Search\SeedCandidates;
use Nebula\Merchandiser\Model\Stock\Salability;
use Nebula\Merchandiser\Model\Stock\StockColumns;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The empty query is the one being changed, and the typed query is the one that
 * must not be. Opening the picker on a category should offer that category's
 * neighbourhood; typing a SKU must still reach a product in another branch,
 * which is the only thing search is for.
 */
class ProductFinderSeedTest extends TestCase
{
    /** @var list<array{ids: list<int>|null, storeId: int, calls: list<string>}> one per query issued */
    private array $issued = [];

    /** @var list<int> the size each successive collection reports */
    private array $sizes = [];

    private SeedCandidates $candidates;

    private ProductFinder $finder;

    protected function setUp(): void
    {
        $this->candidates = $this->createMock(SeedCandidates::class);

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturnCallback(fn (): Collection => $this->collection());

        $this->finder = new ProductFinder(
            $factory,
            $this->createStub(ProductThumbnailResolver::class),
            $this->candidates,
            new StockColumns($this->createStub(ScopeConfigInterface::class)),
            new Salability(
                $this->createStub(Manager::class),
                $this->createStub(ObjectManagerInterface::class),
                $this->createStub(StoreManagerInterface::class),
                $this->createStub(LoggerInterface::class)
            )
        );
    }

    public function testASeededPickerOffersTheCategorySubcategoriesFirst(): void
    {
        $this->candidates->method('subcategories')->willReturn([4, 5, 6]);
        $this->candidates->expects(self::never())->method('branch');
        $this->sizes = [46];

        $result = $this->seed();

        self::assertSame(SeedCandidates::SCOPE_SUBCATEGORIES, $result['seedScope']);
        self::assertSame(46, $result['total']);
        self::assertCount(1, $this->issued);
        self::assertSame([4, 5, 6], $this->issued[0]['ids']);
    }

    public function testALeafCategoryFallsBackToTheBranchAroundIt(): void
    {
        $this->candidates->expects(self::once())->method('subcategories')->willReturn([]);
        $this->candidates->expects(self::once())->method('branch')->willReturn([10, 11]);
        $this->sizes = [800];

        $result = $this->seed();

        self::assertSame(SeedCandidates::SCOPE_BRANCH, $result['seedScope']);
        self::assertCount(1, $this->issued);
        self::assertSame([10, 11], $this->issued[0]['ids']);
    }

    /**
     * A scope is taken on what it shows, not on what it contains. Siblings that
     * are all disabled pass the candidate check and then filter down to nothing,
     * and stopping there would seed an empty picker with no explanation — which
     * reads as a broken page rather than as a filter.
     */
    public function testAScopeWithCandidatesButNoVisibleProductsKeepsFallingThrough(): void
    {
        $this->candidates->expects(self::once())->method('subcategories')->willReturn([4, 5]);
        $this->candidates->expects(self::once())->method('branch')->willReturn([10, 11]);
        $this->sizes = [0, 0, 1181];

        $result = $this->seed();

        self::assertSame(SeedCandidates::SCOPE_CATALOGUE, $result['seedScope']);
        self::assertSame(1181, $result['total']);
        self::assertCount(3, $this->issued);
        self::assertNull($this->issued[2]['ids'], 'the last resort is the unrestricted catalogue');
    }

    public function testACategoryWithNoNeighbourhoodAtAllGetsTheCatalogue(): void
    {
        $this->candidates->expects(self::once())->method('subcategories')->willReturn([]);
        $this->candidates->expects(self::once())->method('branch')->willReturn([]);
        $this->sizes = [1181];

        $result = $this->seed();

        self::assertSame(SeedCandidates::SCOPE_CATALOGUE, $result['seedScope']);
        self::assertCount(1, $this->issued);
        self::assertNull($this->issued[0]['ids']);
    }

    /**
     * The seed narrows what is offered, never what is searched. A merchandiser
     * typing a SKU that lives in another branch expects to find it.
     */
    public function testATypedQueryIsNotNarrowedByTheSeed(): void
    {
        $this->candidates->expects(self::never())->method('subcategories');
        $this->candidates->expects(self::never())->method('branch');
        $this->sizes = [3];

        $result = $this->finder->search('WSH12', 1, 24, [], true, false, false, 0);

        self::assertArrayNotHasKey('seedScope', $result);
        self::assertCount(1, $this->issued);
        self::assertNull($this->issued[0]['ids']);
    }

    public function testStoreScopeReachesASeededQuery(): void
    {
        $this->candidates->expects(self::once())->method('subcategories')->willReturn([4]);
        $this->sizes = [1];

        $this->seed(storeId: 3);

        self::assertSame(3, $this->issued[0]['storeId']);
    }

    /**
     * Count before paging. A seeded query that counts after paging reports
     * "24 of 24" on an 800-product branch, which is how a merchandiser concludes
     * a product does not exist.
     */
    public function testTheTotalIsCountedBeforeThePageIsTaken(): void
    {
        $this->candidates->expects(self::once())->method('subcategories')->willReturn([4]);
        $this->sizes = [800];

        $this->seed();

        $calls = $this->issued[0]['calls'];
        self::assertLessThan(
            array_search('setPageSize', $calls, true),
            array_search('getSize', $calls, true)
        );
    }

    /**
     * @return array{total: int, page: int, pageSize: int, seedScope: string, items: list<mixed>}
     */
    private function seed(int $storeId = 0): array
    {
        return $this->finder->seed(8, 1, 24, [], true, false, false, $storeId);
    }

    /**
     * A collection that records what the finder asked of it and reports the next
     * queued size. Nothing is hydrated: what this class must be held to is which
     * products it asks for, not how it renders them.
     */
    private function collection(): Collection
    {
        $index = count($this->issued);
        $this->issued[] = ['ids' => null, 'storeId' => 0, 'calls' => []];

        $collection = $this->createStub(Collection::class);
        $record = function (string $method) use ($index): void {
            $this->issued[$index]['calls'][] = $method;
        };

        foreach (['addAttributeToSelect', 'addAttributeToFilter', 'addFieldToFilter', 'setOrder'] as $method) {
            $collection->method($method)->willReturnCallback(
                static function () use ($record, $method, $collection) {
                    $record($method);

                    return $collection;
                }
            );
        }

        $collection->method('setStoreId')->willReturnCallback(
            function (int $storeId) use ($index, $record, $collection): Collection {
                $record('setStoreId');
                $this->issued[$index]['storeId'] = $storeId;

                return $collection;
            }
        );

        $collection->method('addIdFilter')->willReturnCallback(
            function (array $ids) use ($index, $record, $collection): Collection {
                $record('addIdFilter');
                $this->issued[$index]['ids'] = $ids;

                return $collection;
            }
        );

        $collection->method('getSize')->willReturnCallback(
            function () use ($record, $index): int {
                $record('getSize');

                return $this->sizes[$index] ?? 0;
            }
        );

        $collection->method('setPageSize')->willReturnCallback(
            static function () use ($record, $collection) {
                $record('setPageSize');

                return $collection;
            }
        );
        $collection->method('setCurPage')->willReturnCallback(
            static function () use ($record, $collection) {
                $record('setCurPage');

                return $collection;
            }
        );

        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));

        return $collection;
    }
}
