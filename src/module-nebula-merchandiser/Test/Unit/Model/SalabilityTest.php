<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventorySalesApi\Api\AreProductsSalableInterface;
use Magento\InventorySalesApi\Api\Data\IsProductSalableResultInterface;
use Magento\InventorySalesApi\Api\StockResolverInterface;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Merchandiser\Model\Stock\Salability;
use PHPUnit\Framework\TestCase;

class SalabilityTest extends TestCase
{
    private const ITEMS = [
        ['sku' => 'A', 'in_stock' => false],
        ['sku' => '24', 'in_stock' => true],
    ];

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

    /**
     * @param bool $enabled
     * @param array<string, array{int, list<string>}|null> $websites code => [stock id, salable SKUs]
     */
    private function salability(bool $enabled, array $websites): Salability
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

        $areSalable = $this->createStub(AreProductsSalableInterface::class);
        $areSalable->method('execute')->willReturnCallback(function (array $skus, int $stockId) use ($websites): array {
            $salable = array_column(array_filter($websites), 1, 0)[$stockId];

            return array_map(function (string $sku) use ($salable): IsProductSalableResultInterface {
                $result = $this->createStub(IsProductSalableResultInterface::class);
                $result->method('getSku')->willReturn($sku);
                $result->method('isSalable')->willReturn(in_array($sku, $salable, true));

                return $result;
            }, $skus);
        });

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [StockResolverInterface::class, $resolver],
            [AreProductsSalableInterface::class, $areSalable],
        ]);

        $website = function (string $code): WebsiteInterface {
            $stub = $this->createStub(WebsiteInterface::class);
            $stub->method('getCode')->willReturn($code);

            return $stub;
        };
        $store = $this->createStub(StoreInterface::class);
        $store->method('getWebsiteId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $storeManager->method('getWebsite')->willReturnCallback(static fn () => $website('eu'));
        $storeManager->method('getWebsites')->willReturn(array_map($website, array_keys($websites)));

        return new Salability($manager, $objectManager, $storeManager);
    }
}
