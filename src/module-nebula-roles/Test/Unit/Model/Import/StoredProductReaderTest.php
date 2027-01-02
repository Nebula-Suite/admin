<?php

declare(strict_types=1);

namespace Nebula\Roles\Test\Unit\Model\Import;

use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use Nebula\Roles\Model\Import\PriceColumns;
use Nebula\Roles\Model\Import\StoredProduct;
use Nebula\Roles\Model\Import\StoredProductReader;
use Nebula\Roles\Model\Import\StoreViewValues;

final class StoredProductReaderTest extends ImportColumnTestCase
{
    private const SCOPES = [
        'price' => ScopedAttributeInterface::SCOPE_WEBSITE,
        'msrp' => ScopedAttributeInterface::SCOPE_STORE,
        'cost' => ScopedAttributeInterface::SCOPE_GLOBAL,
    ];

    /** @var array<string, mixed> */
    private array $raw = ['price' => '7.0000', 'price_type' => '1'];

    protected function setUp(): void
    {
        $this->tables = [
            'catalog_product_entity' => [['link_id' => '9', 'type_id' => 'bundle']],
            'price_table' => [
                ['attribute_id' => '1', 'store_id' => '1', 'value' => '8.0000'],
                ['attribute_id' => '2', 'store_id' => '2', 'value' => null],
            ],
        ];
    }

    public function testAProductThatDoesNotExistGivesNothing(): void
    {
        $this->assertNull($this->reader()->read('NEW', ['price'], true));
    }

    public function testDefaultStoreViewAndStockValuesAreRead(): void
    {
        $stored = $this->reader()->read('A', ['price', 'msrp', 'cost', 'qty'], false);

        $this->assertInstanceOf(StoredProduct::class, $stored);
        $this->assertSame([9, 'bundle', '1'], [$stored->linkId, $stored->type, $stored->priceType]);
        $this->assertSame('7.0000', $stored->valueAt('price', 0));
        $this->assertSame('8.0000', $stored->valueAt('price', 1));
        $this->assertSame('7.0000', $stored->valueAt('price', 2));
        $this->assertNull($stored->valueAt('msrp', 2));
        $this->assertEquals(10, $stored->valueAt('qty', 0));
        $this->assertFalse($stored->hasPriceRows);
    }

    public function testAProductWithOneStoredValueIsRead(): void
    {
        $this->raw = ['price' => '7.0000'];

        $this->assertSame('7.0000', $this->reader()->read('A', ['price', 'msrp'], false)?->valueAt('price', 0));
    }

    public function testPriceRowsAreLookedUpOnlyWhenAskedFor(): void
    {
        $this->assertTrue($this->reader()->read('A', ['price', 'msrp'], true)?->hasPriceRows);
    }

    public function testARowWritesTheStoreViewsOfItsScope(): void
    {
        $values = $this->storeViewValues($this->products());

        $this->assertSame([0], $values->writtenBy('', 'price'));
        $this->assertSame([1, 2], $values->writtenBy('default', 'price'));
        $this->assertSame([1], $values->writtenBy('default', 'msrp'));
        $this->assertSame([0], $values->writtenBy('default', 'cost'));
        $this->assertSame([0], $values->writtenBy('default', 'qty'));
    }

    private function reader(): StoredProductReader
    {
        $products = $this->products();
        $item = $this->createStub(StockItemInterface::class);
        $item->method('getQty')->willReturn(10.0);
        $stock = $this->createStub(StockRegistryInterface::class);
        $stock->method('getStockItemBySku')->willReturn($item);
        $priceColumns = $this->createStub(PriceColumns::class);
        $priceColumns->method('hasPriceRows')->willReturn(true);

        return new StoredProductReader(
            $products,
            $stock,
            $this->database(),
            $this->metadataPool(),
            $this->storeViewValues($products),
            $priceColumns
        );
    }

    private function products(): ProductResource
    {
        $products = $this->createStub(ProductResource::class);
        $products->method('getIdBySku')->willReturnCallback(static fn (string $sku): int|false => $sku === 'A' ? 5 : false);
        // As core: only stored values, and a bare value when there is just one.
        $products->method('getAttributeRawValue')->willReturnCallback(function (int $id, array $codes): mixed {
            $values = array_intersect_key(['sku' => 'A'] + $this->raw, array_flip($codes));

            return count($values) === 1 ? current($values) : $values;
        });
        $attributes = [];
        foreach (array_keys(self::SCOPES) as $index => $code) {
            $attributes[$code] = $this->createStub(Attribute::class);
            $attributes[$code]->method('getId')->willReturn($index + 1);
            $attributes[$code]->method('isStatic')->willReturn(false);
            $attributes[$code]->method('getBackendTable')->willReturn('price_table');
            $attributes[$code]->method('getIsGlobal')->willReturn(self::SCOPES[$code]);
        }
        $products->method('getAttribute')->willReturnCallback(static fn (string $code) => $attributes[$code] ?? false);

        return $products;
    }

    private function storeViewValues(ProductResource $products): StoreViewValues
    {
        $website = $this->createStub(Website::class);
        $website->method('getStoreIds')->willReturn(['1' => '1', '2' => '2']);
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn('1');
        $store->method('getWebsite')->willReturn($website);
        $manager = $this->createStub(StoreManagerInterface::class);
        $manager->method('getStore')->willReturn($store);

        return new StoreViewValues($products, $this->database(), $this->metadataPool(), $manager);
    }
}
