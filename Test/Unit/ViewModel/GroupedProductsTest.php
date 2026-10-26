<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Link\Product\Collection;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\ViewModel\GroupedProducts;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use PHPUnit\Framework\TestCase;

class GroupedProductsTest extends TestCase
{
    private bool $orderedByPosition = false;

    public function testChildrenCarryTheirDefaultQuantityInStoredOrder(): void
    {
        $children = $this->viewModel()->getChildren($this->grouped([
            ['id' => 33, 'sku' => '24-WG085', 'qty' => '2.0000'],
            ['id' => 34, 'sku' => '24-WG086', 'qty' => '0.0000'],
        ]));

        self::assertTrue($this->orderedByPosition, 'the picker posts row index as position');
        self::assertSame([33, 34], array_column($children, 'id'));
        self::assertSame([2.0, 0.0], array_column($children, 'qty'));
    }

    public function testANewProductHasNoChildren(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(null);

        self::assertSame([], $this->viewModel()->getChildren($product));
    }

    private function viewModel(): GroupedProducts
    {
        $thumbnails = $this->createStub(ProductThumbnailResolver::class);
        $thumbnails->method('resolve')->willReturn('');

        return new GroupedProducts($thumbnails, $this->createStub(StoreManagerInterface::class));
    }

    /**
     * @param list<array{id: int, sku: string, qty: string}> $rows
     * @return \Magento\Catalog\Model\Product
     */
    private function grouped(array $rows): Product
    {
        $items = array_map(function (array $row): Product {
            $child = $this->createStub(Product::class);
            $child->method('getId')->willReturn($row['id']);
            $child->method('getSku')->willReturn($row['sku']);
            $child->method('getQty')->willReturn($row['qty']);

            return $child;
        }, $rows);

        $collection = $this->createStub(Collection::class);
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('setPositionOrder')->willReturnCallback(function () use ($collection) {
            $this->orderedByPosition = true;

            return $collection;
        });
        $collection->method('getIterator')->willReturn(new \ArrayIterator($items));

        $type = $this->createStub(Grouped::class);
        $type->method('getAssociatedProductCollection')->willReturn($collection);

        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(45);
        $product->method('getTypeInstance')->willReturn($type);

        return $product;
    }
}
