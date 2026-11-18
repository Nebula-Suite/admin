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
 * A product row is a Cmd-K palette row only when it carries a url; without one the palette skips it.
 */
class ProductSourcePaletteRowTest extends TestCase
{
    public function testARowOpensTheProductEditPageAndIsQualifiedBySku(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn('42');
        $product->method('getSku')->willReturn('24-MB01');
        $product->method('getName')->willReturn('Joust Duffle Bag');
        $product->method('getTypeId')->willReturn('simple');

        $collection = $this->createStub(Collection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$product]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->expects(self::once())
            ->method('getUrl')
            ->with('catalog/product/edit', ['id' => 42])
            ->willReturn('/admin/catalog/product/edit/id/42/');

        $source = new ProductSource($factory, $this->createStub(ImageHelper::class), $urlBuilder);
        $row = $source->search('24-MB01', 1, 5, [])[0];

        self::assertSame('Joust Duffle Bag', $row['name']);
        self::assertSame('24-MB01', $row['meta']);
        self::assertSame('/admin/catalog/product/edit/id/42/', $row['url']);
        self::assertSame('24-MB01', $row['ref']);
    }

    /**
     * The palette resolves a remembered product by its `ref`, so resolve() must take that value
     * back and return a row the palette can open.
     */
    public function testAResolvedRowCarriesThePaletteKeys(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn('42');
        $product->method('getSku')->willReturn('24-MB01');
        $product->method('getName')->willReturn('Joust Duffle Bag');
        $product->method('getTypeId')->willReturn('simple');

        $collection = $this->createMock(Collection::class);
        $collection->expects(self::once())
            ->method('addAttributeToFilter')
            ->with('sku', ['in' => ['24-MB01']])
            ->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$product]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturn('/admin/catalog/product/edit/id/42/');

        $source = new ProductSource($factory, $this->createStub(ImageHelper::class), $urlBuilder);
        $row = $source->resolve(['24-MB01'])[0];

        self::assertSame('24-MB01', $row['ref']);
        self::assertSame('24-MB01', $row['meta']);
        self::assertSame('/admin/catalog/product/edit/id/42/', $row['url']);
    }
}
