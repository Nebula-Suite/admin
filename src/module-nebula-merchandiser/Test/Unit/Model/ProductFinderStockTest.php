<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Nebula\Merchandiser\Model\Search\ProductFinder;
use Nebula\Merchandiser\Model\Search\SeedCandidates;
use Nebula\Merchandiser\Model\Stock\StockColumns;
use Nebula\Theme\ViewModel\ProductThumbnailResolver;
use PHPUnit\Framework\TestCase;

/**
 * A card added with Add products must say the same about stock as a card that was
 * already in the category, so the picker result carries `in_stock` and `qty`.
 */
class ProductFinderStockTest extends TestCase
{
    /** @var list<string> */
    private array $calls = [];

    public function testAnInStockProductIsReportedInStock(): void
    {
        $item = $this->search([$this->product(1, ['qty' => '19.0000', 'is_in_stock' => '1'])])['items'][0];

        self::assertTrue($item['in_stock']);
        self::assertSame(19.0, $item['qty']);
    }

    public function testAnOutOfStockProductIsReportedOutOfStock(): void
    {
        $item = $this->search([$this->product(1, ['qty' => '0.0000', 'is_in_stock' => '0'])])['items'][0];

        self::assertFalse($item['in_stock']);
        self::assertSame(0.0, $item['qty']);
    }

    public function testAProductWithoutAStockRowIsOutOfStockWithNoQuantity(): void
    {
        $item = $this->search([$this->product(1, [])])['items'][0];

        self::assertFalse($item['in_stock']);
        self::assertNull($item['qty']);
    }

    /**
     * The total is what the picker prints. Joining stock before the count would
     * let a stock filter or a duplicate row change it.
     */
    public function testTheStockJoinComesAfterTheCountAndBeforeTheRead(): void
    {
        $this->search([$this->product(1, ['is_in_stock' => '1'])]);

        self::assertSame(['getSize', 'joinField', 'joinField', 'setPageSize'], array_values(array_intersect(
            $this->calls,
            ['getSize', 'joinField', 'setPageSize']
        )));
    }

    /**
     * @param list<Product> $products
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    private function search(array $products): array
    {
        $collection = $this->createStub(Collection::class);
        foreach (['setStoreId', 'addAttributeToSelect', 'addAttributeToFilter', 'setOrder'] as $method) {
            $collection->method($method)->willReturnSelf();
        }
        $collection->method('getSize')->willReturnCallback(function () use ($products): int {
            $this->calls[] = 'getSize';

            return count($products);
        });
        $collection->method('joinField')->willReturnCallback(function (): void {
            $this->calls[] = 'joinField';
        });
        $collection->method('setPageSize')->willReturnCallback(function () use ($collection): Collection {
            $this->calls[] = 'setPageSize';

            return $collection;
        });
        $collection->method('setCurPage')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($products));

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $finder = new ProductFinder(
            $factory,
            $this->createStub(ProductThumbnailResolver::class),
            $this->createStub(SeedCandidates::class),
            new StockColumns()
        );

        return $finder->search('tee', 1, 24, [], true, false, false);
    }

    /**
     * @param array<string, string> $stock
     */
    private function product(int $id, array $stock): Product
    {
        $data = $stock + ['status' => 1, 'visibility' => 4];
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getSku')->willReturn('SKU-' . $id);
        $product->method('getName')->willReturn('Product ' . $id);
        $product->method('getPrice')->willReturn('10');
        $product->method('getTypeId')->willReturn('simple');
        $product->method('getData')->willReturnCallback(static fn (string $key) => $data[$key] ?? null);

        return $product;
    }
}
