<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\InventorySalesApi\Model\GetStockItemsDataInterface;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Model\Stock\Salability;
use PHPUnit\Framework\TestCase;

class SalabilityTest extends TestCase
{
    private const ITEMS = [
        ['sku' => 'A', 'in_stock' => false],
        ['sku' => '24', 'in_stock' => true],
    ];

    private int $reads = 0;

    public function testWithoutInventoryTheStockRowStands(): void
    {
        self::assertSame(self::ITEMS, $this->salability(false, [])->mark(self::ITEMS, 0));
    }

    public function testAllStoreViewsIsSalableWhenAnyWebsiteStockCanSell(): void
    {
        $salability = $this->salability(true, ['base' => [1, []], 'eu' => [2, ['A']]]);

        self::assertSame([true, false], array_column($salability->mark(self::ITEMS, 0), 'in_stock'));
    }

    public function testAStoreViewIsAnsweredByItsOwnWebsiteStock(): void
    {
        $salability = $this->salability(true, ['base' => [1, ['24']], 'eu' => [2, ['A']]]);

        self::assertSame([true, false], array_column($salability->mark(self::ITEMS, 5), 'in_stock'));
    }

    public function testAWebsiteWithoutAStockLeavesTheStockRow(): void
    {
        $salability = $this->salability(true, ['base' => null]);

        self::assertSame(self::ITEMS, $salability->mark(self::ITEMS, 0));
    }

    public function testAProductMissingFromTheDefaultStockIndexKeepsItsStockRow(): void
    {
        $salability = $this->salability(true, ['base' => [1, []]], ['A', '24']);

        self::assertSame(self::ITEMS, $salability->mark(self::ITEMS, 0));
    }

    public function testAProductMissingFromAnotherStockCannotSellThere(): void
    {
        $salability = $this->salability(true, ['base' => [2, []]], ['A', '24']);

        self::assertSame([false, false], array_column($salability->mark(self::ITEMS, 0), 'in_stock'));
    }

    public function testStockReadsGrowWithStocksAndNotWithCards(): void
    {
        $salability = $this->salability(true, ['base' => [1, []], 'eu' => [2, []]]);
        $items = array_map(static fn (int $i): array => ['sku' => "S$i", 'in_stock' => true], range(1, 100));

        $salability->mark(array_slice($items, 0, 1), 0);
        self::assertSame(2, $this->reads);

        $this->reads = 0;
        $salability->mark($items, 0);
        self::assertSame(2, $this->reads);
    }

    public function testAnUnreadableStockIndexLeavesTheStockRow(): void
    {
        $salability = $this->salability(true, ['base' => [1, []], 'eu' => [2, null]]);

        self::assertSame(self::ITEMS, $salability->mark(self::ITEMS, 0));
    }

    /**
     * @param bool $enabled
     * @param array<string, array{int, list<string>|null}|null> $websites code => [stock id, salable SKUs or null
     *     for an index that cannot be read]
     * @param list<string> $unindexed SKUs no stock index has a row for
     */
    private function salability(bool $enabled, array $websites, array $unindexed = []): Salability
    {
        $manager = $this->createStub(Manager::class);
        $manager->method('isEnabled')->willReturn($enabled);

        $resolver = $this->createStub(StockResolverInterface::class);
        $resolver->method('execute')->willReturnCallback(function (string $type, string $code) use ($websites) {
            if ($websites[$code] === null) {
                throw new NoSuchEntityException();
            }
            $stock = $this->createStub(StockInterface::class);
            $stock->method('getStockId')->willReturn($websites[$code][0]);

            return $stock;
        });

        $stockData = $this->createStub(GetStockItemsDataInterface::class);
        $stockData->method('execute')->willReturnCallback(function (array $skus, int $stockId) use ($websites, $unindexed): array {
            $this->reads++;
            $salable = array_column(array_filter($websites), 1, 0)[$stockId];
            if ($salable === null) {
                throw new LocalizedException(__('Could not receive Stock Item data'));
            }

            $rows = [];
            foreach (array_diff($skus, $unindexed) as $sku) {
                $rows[$sku] = [GetStockItemsDataInterface::IS_SALABLE => (int) in_array($sku, $salable, true)];
            }

            return $rows;
        });

        $defaultStock = $this->createStub(DefaultStockProviderInterface::class);
        $defaultStock->method('getId')->willReturn(1);

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [StockResolverInterface::class, $resolver],
            [GetStockItemsDataInterface::class, $stockData],
            [DefaultStockProviderInterface::class, $defaultStock],
        ]);

        $website = function (string $code): WebsiteInterface {
            $stub = $this->createStub(WebsiteInterface::class);
            $stub->method('getCode')->willReturn($code);

            return $stub;
        };
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnMap([[5, $store]]);
        $storeManager->method('getWebsite')->willReturnMap([[1, $website('eu')]]);
        $storeManager->method('getWebsites')->willReturn(array_map($website, array_keys($websites)));

        return new Salability($manager, $objectManager, $storeManager, $this->createStub(LoggerInterface::class));
    }
}
