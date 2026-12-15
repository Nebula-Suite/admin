<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Assignment\Writer;
use Nebula\Merchandiser\Model\Config;

/**
 * In a store view the order is the store view's and the membership is the
 * category's. A reorder that reached `catalog_category_product` from a store
 * view would change every other store view's order behind the merchant's back.
 */
class WriterStoreOrderTest extends TestCase
{
    private const GLOBAL = [1 => 1, 2 => 2, 3 => 3];

    private AdapterInterface&MockObject $connection;
    private StoreOrderInterface&MockObject $storeOrder;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->storeOrder = $this->createMock(StoreOrderInterface::class);
    }

    public function testAReorderInAStoreViewWritesItsOrderAndNotTheCategory(): void
    {
        $this->connection->expects(self::never())->method('insertOnDuplicate');
        $this->connection->expects(self::never())->method('delete');
        $this->storeOrder->expects(self::once())->method('move')
            ->with(8, 2, [3 => 0, 1 => 4], self::GLOBAL);

        $result = $this->writer(own: true, order: [2 => 1, 1 => 2, 3 => 3])
            ->apply(8, ['moved' => [3 => 0, 1 => 4]], 2);

        self::assertSame(['written' => 2, 'removed' => 0, 'total' => 3], $result);
    }

    /**
     * The store order starts from the global one, which is why the writer hands
     * over the global positions with every move.
     */
    public function testTheFirstReorderInAStoreViewStartsFromTheGlobalOrder(): void
    {
        $this->connection->expects(self::never())->method('insertOnDuplicate');
        $this->storeOrder->expects(self::once())->method('move')->with(8, 2, [3 => 0], self::GLOBAL);

        $this->writer(own: false, order: self::GLOBAL)->apply(8, ['moved' => [3 => 0]], 2);
    }

    public function testAddingWithoutAnOwnOrderWritesTheCategoryAndStartsNoStoreOrder(): void
    {
        $this->connection->expects(self::once())->method('insertOnDuplicate')
            ->with('catalog_category_product', [['category_id' => 8, 'product_id' => 9, 'position' => 0]], ['position']);
        $this->storeOrder->expects(self::never())->method('move');

        $this->writer(own: false, order: self::GLOBAL)->apply(8, ['added' => [9 => 0]], 2);
    }

    /**
     * With an order of its own, the page's position for an added product is a
     * store position: the store view gets it, the category gets the product at
     * its own top.
     */
    public function testAddingWithAnOwnOrderPlacesGloballyAndPositionsInTheStoreView(): void
    {
        $this->connection->expects(self::once())->method('insertOnDuplicate')
            ->with('catalog_category_product', [['category_id' => 8, 'product_id' => 9, 'position' => 0]], ['position']);
        $this->storeOrder->expects(self::once())->method('move')->with(8, 2, [9 => 7], self::GLOBAL);

        $this->writer(own: true, order: [3 => 1, 2 => 6, 1 => 8, 9 => 9])->apply(8, ['added' => [9 => 7]], 2);
    }

    public function testRemovingInAStoreViewRemovesFromTheCategoryOnly(): void
    {
        $this->connection->expects(self::once())->method('delete')
            ->with('catalog_category_product', ['category_id = ?' => 8, 'product_id IN (?)' => [2]]);
        $this->storeOrder->expects(self::never())->method('move');

        $this->writer(own: true, order: [1 => 1, 3 => 3])->apply(8, ['removed' => [2]], 2);
    }

    public function testAMoveToARankIsResolvedAgainstTheStoreViewsOrder(): void
    {
        $this->connection->expects(self::never())->method('insertOnDuplicate');
        $this->storeOrder->expects(self::once())->method('move')->with(8, 2, [1 => 31], self::GLOBAL);

        $this->writer(own: true, order: [1 => 10, 2 => 20, 3 => 30])->apply(8, ['move' => [1 => 3]], 2);
    }

    public function testRenumberingInAStoreViewRenumbersItsOrder(): void
    {
        $this->connection->expects(self::never())->method('insertOnDuplicate');
        $this->storeOrder->expects(self::once())->method('move')->with(8, 2, [3 => 1, 1 => 2, 2 => 3], self::GLOBAL);

        $this->writer(own: true, order: [3 => -5, 1 => 0, 2 => 0])->normalise(8, 2);
    }

    /**
     * Without a store order to write to, a store scoped save is what it always
     * was: a write to the category.
     */
    public function testWithoutStoreOrdersAStoreViewWritesTheCategory(): void
    {
        $this->connection->expects(self::once())->method('insertOnDuplicate')
            ->with('catalog_category_product', [['category_id' => 8, 'product_id' => 3, 'position' => 0]], ['position']);
        $this->storeOrder->expects(self::never())->method('move');

        $this->writer(own: false, order: self::GLOBAL, supported: false)->apply(8, ['moved' => [3 => 0]], 2);
    }

    public function testResettingDropsTheStoreViewsOrder(): void
    {
        $this->connection->expects(self::never())->method('delete');
        $this->storeOrder->expects(self::once())->method('reset')->with(8, 2);

        $this->writer(own: true, order: self::GLOBAL)->resetStoreOrder(8, 2);
    }

    public function testTheGlobalOrderCannotBeReset(): void
    {
        $this->connection->expects(self::never())->method('delete');
        $this->storeOrder->expects(self::never())->method('reset');

        $this->expectException(LocalizedException::class);
        $this->writer(own: false, order: self::GLOBAL)->resetStoreOrder(8, 0);
    }

    /**
     * @param array<int, int> $order the store view's order as the reader reports it
     */
    private function writer(bool $own, array $order, bool $supported = true): Writer
    {
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $reader = $this->createStub(Reader::class);
        $reader->method('orderScope')->willReturnCallback(
            static fn (int $storeId): int => $supported ? $storeId : 0
        );
        $reader->method('hasOwnOrder')->willReturn($own);
        $reader->method('positions')->willReturn(self::GLOBAL);
        $reader->method('scopedPositions')->willReturn($order);
        $reader->method('count')->willReturn(3);

        $config = $this->createStub(Config::class);
        $config->method('addsToTop')->willReturn(true);

        $indexer = $this->createStub(IndexerInterface::class);
        $indexer->method('isScheduled')->willReturn(false);
        $registry = $this->createStub(IndexerRegistry::class);
        $registry->method('get')->willReturn($indexer);

        return new Writer(
            $resource,
            $reader,
            $registry,
            $config,
            $this->createStub(LoggerInterface::class),
            $this->storeOrder
        );
    }
}
