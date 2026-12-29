<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use Nebula\Merchandiser\Model\Assignment\GlobalOrderOnly;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Card\CardBadgePool;
use Nebula\Merchandiser\Model\Stock\Salability;
use Nebula\Merchandiser\Model\Stock\StockColumns;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The free package's side of the store order seam: with nothing behind it,
 * every store view reads the one global order and nothing can write another.
 */
class StoreOrderSeamTest extends TestCase
{
    private const GLOBAL = [4 => -2, 1 => 1, 7 => 1];

    public function testTheFreeStoreOrderIsTheGlobalOrder(): void
    {
        $order = new GlobalOrderOnly();

        self::assertFalse($order->isSupported());
        self::assertSame([], $order->storeIds(8));
        self::assertSame(self::GLOBAL, $order->positions(8, 2, self::GLOBAL));
    }

    public function testTheFreeStoreOrderRefusesToWrite(): void
    {
        $this->expectException(LocalizedException::class);
        (new GlobalOrderOnly())->move(8, 2, [1 => 0], self::GLOBAL);
    }

    public function testTheFreeStoreOrderRefusesToReset(): void
    {
        $this->expectException(LocalizedException::class);
        (new GlobalOrderOnly())->reset(8, 2);
    }

    public function testWithoutStoreOrdersEveryStoreViewReadsTheGlobalOrder(): void
    {
        $reader = $this->reader(new GlobalOrderOnly());

        self::assertSame(0, $reader->orderScope(2));
        self::assertFalse($reader->hasOwnOrder(8, 2));
        self::assertSame([], $reader->storesWithOwnOrder(8));
        self::assertSame(self::GLOBAL, $reader->scopedPositions(8, 2));
    }

    public function testAStoreViewWithItsOwnOrderReadsThatOrder(): void
    {
        $storeOrder = $this->createMock(StoreOrderInterface::class);
        $storeOrder->method('isSupported')->willReturn(true);
        $storeOrder->method('storeIds')->willReturn([2]);
        $storeOrder->expects(self::once())->method('positions')
            ->with(8, 2, self::GLOBAL)
            ->willReturn([7 => 0, 4 => 1, 1 => 2]);
        $reader = $this->reader($storeOrder);

        self::assertSame(2, $reader->orderScope(2));
        self::assertTrue($reader->hasOwnOrder(8, 2));
        self::assertFalse($reader->hasOwnOrder(8, 3));
        self::assertSame([2], $reader->storesWithOwnOrder(8));
        self::assertSame([7 => 0, 4 => 1, 1 => 2], $reader->scopedPositions(8, 2));
    }

    /**
     * The global scope never asks the store order, whatever it supports.
     */
    public function testTheGlobalScopeReadsTheCategory(): void
    {
        $storeOrder = $this->createMock(StoreOrderInterface::class);
        $storeOrder->method('isSupported')->willReturn(true);
        $storeOrder->expects(self::never())->method('positions');

        self::assertSame(self::GLOBAL, $this->reader($storeOrder)->scopedPositions(8, 0));
    }

    private function reader(StoreOrderInterface $storeOrder): Reader
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('order')->willReturnSelf();

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturn(array_map(
            static fn (int $id, int $position): array => ['product_id' => (string) $id, 'position' => (string) $position],
            array_keys(self::GLOBAL),
            self::GLOBAL
        ));

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new Reader(
            $resource,
            $this->createStub(CollectionFactory::class),
            $this->createStub(ProductThumbnailResolver::class),
            $this->createStub(CardBadgePool::class),
            $storeOrder,
            new StockColumns($this->createStub(ScopeConfigInterface::class)),
            new Salability(
                $this->createStub(Manager::class),
                $this->createStub(ObjectManagerInterface::class),
                $this->createStub(StoreManagerInterface::class),
                $this->createStub(LoggerInterface::class)
            )
        );
    }
}
