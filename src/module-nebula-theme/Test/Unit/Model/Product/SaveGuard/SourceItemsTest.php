<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product\SaveGuard;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\InventoryCatalogAdminUi\Model\GetSourceItemsDataBySku;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface;
use Magento\InventoryLowQuantityNotification\Model\ResourceModel\SourceItemConfiguration\GetData;
use Nebula\Theme\Model\Product\SaveGuard\SourceItems;
use Nebula\Theme\Model\Product\SourceItemRows;
use PHPUnit\Framework\TestCase;

class SourceItemsTest extends TestCase
{
    use PostBackedRequest;

    public function testASimpleProductOnAMultiSourceShopKeepsItsSources(): void
    {
        $this->preserver()->preserve($this->product('simple'), $this->request([]));

        self::assertSame([
            ['source_code' => 'default', 'quantity' => 10, 'status' => 1, 'notify_stock_qty' => 1, 'notify_stock_qty_use_default' => '1'],
            ['source_code' => 'wh2', 'quantity' => 5, 'status' => 1, 'notify_stock_qty' => 3, 'notify_stock_qty_use_default' => '0'],
        ], $this->post['sources']['assigned_sources']);
    }

    /** MSI copies the request's sources onto every product saved in it, so a parent's rows would overwrite its children. */
    public function testAProductTypeWithoutStockOfItsOwnGetsNoSources(): void
    {
        $this->preserver()->preserve($this->product('configurable'), $this->request([]));

        self::assertArrayNotHasKey('sources', $this->post);
    }

    public function testPostedSourcesAreTakenAsSent(): void
    {
        $this->preserver()->preserve($this->product('simple'), $this->request(['sources' => ['assigned_sources' => []]]));

        self::assertSame([], $this->post['sources']['assigned_sources']);
    }

    private function preserver(): SourceItems
    {
        $managed = $this->createStub(IsSourceItemManagementAllowedForProductTypeInterface::class);
        $managed->method('execute')->willReturnCallback(static fn (string $type) => in_array($type, ['simple', 'virtual'], true));
        $singleSource = $this->createStub(IsSingleSourceModeInterface::class);
        $singleSource->method('execute')->willReturn(false);
        $rows = $this->createStub(GetSourceItemsDataBySku::class);
        $rows->method('execute')->willReturn([
            ['source_code' => 'default', 'quantity' => 10, 'status' => 1],
            ['source_code' => 'wh2', 'quantity' => 5, 'status' => 1],
        ]);
        $notify = $this->createStub(GetData::class);
        $notify->method('execute')->willReturnCallback(
            static fn (string $source) => $source === 'wh2' ? ['notify_stock_qty' => 3] : null
        );

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [IsSourceItemManagementAllowedForProductTypeInterface::class, $managed],
            [IsSingleSourceModeInterface::class, $singleSource],
            [GetSourceItemsDataBySku::class, $rows],
            [GetData::class, $notify],
        ]);
        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturn(true);
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn(1);

        return new SourceItems(new SourceItemRows($modules, $objectManager, $config));
    }

    private function product(string $type): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn($type);
        $product->method('getSku')->willReturn('SKU-1');

        return $product;
    }
}
