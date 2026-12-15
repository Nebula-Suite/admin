<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Nebula\Grid\Model\Selection\ProductSource;
use PHPUnit\Framework\TestCase;

/**
 * The Cmd-K jump asks the product source for an exact SKU and for the id a pasted edit URL carries.
 */
class ProductSourceJumpTest extends TestCase
{
    public function testASkuIsAnExactMatchNotALike(): void
    {
        $row = $this->source('sku', '24-MB01')->findByNumber(' 24-MB01 ')[0];

        self::assertSame('24-MB01', $row['ref']);
        self::assertSame('/admin/catalog/product/edit/id/42/', $row['url']);
    }

    public function testAnEditUrlIdFindsTheProductByEntityId(): void
    {
        $row = $this->source('entity_id', 42)->findById(42)[0];

        self::assertSame(42, $row['id']);
        self::assertSame('24-MB01', $row['ref']);
    }

    public function testAnEmptyTermQueriesNothing(): void
    {
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::never())->method('create');

        $source = new ProductSource($factory, $this->createStub(ImageHelper::class), $this->createStub(UrlInterface::class));

        self::assertSame([], $source->findByNumber('  '));
        self::assertSame([], $source->findById(0));
    }

    /**
     * @param string $attribute
     * @param string|int $condition
     * @return ProductSource
     */
    private function source(string $attribute, string|int $condition): ProductSource
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn('42');
        $product->method('getSku')->willReturn('24-MB01');
        $product->method('getName')->willReturn('Joust Duffle Bag');

        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())
            ->method('addAttributeToFilter')
            ->with($attribute, $condition)
            ->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$product]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturn('/admin/catalog/product/edit/id/42/');

        return new ProductSource($factory, $this->createStub(ImageHelper::class), $urlBuilder);
    }
}
