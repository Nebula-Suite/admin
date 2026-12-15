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
 * A saved picker value is shown from resolve(), so it must carry what a fresh search row carries.
 */
class ProductSourceResolveFieldsTest extends TestCase
{
    public function testAResolvedRowCarriesPriceAndThumbnailLikeASearchRow(): void
    {
        $product = new class extends Product {
            public function __construct()
            {
            }

            public function getId()
            {
                return 42;
            }

            public function getSku()
            {
                return '24-MB01';
            }

            public function getName()
            {
                return 'Joust Duffle Bag';
            }

            public function getTypeId()
            {
                return 'simple';
            }

            public function getPrice()
            {
                return '34.00';
            }

            public function getThumbnail()
            {
                return '/j/o/joust.jpg';
            }
        };

        $selected = [];
        $collection = $this->createStub(Collection::class);
        $collection->method('addAttributeToSelect')->willReturnCallback(
            static function ($attributes) use (&$selected, $collection) {
                $selected[] = $attributes;

                return $collection;
            }
        );
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$product]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $image = $this->createStub(ImageHelper::class);
        $image->method('init')->willReturnSelf();
        $image->method('setImageFile')->willReturnSelf();
        $image->method('resize')->willReturnSelf();
        $image->method('getUrl')->willReturn('/media/joust-80.jpg');

        $source = new ProductSource($factory, $image, $this->createStub(UrlInterface::class));
        $resolved = $source->resolve(['24-MB01'])[0];
        $searched = $source->search('', 1, 5, [])[0];

        self::assertSame(34.0, $resolved['price']);
        self::assertSame('/media/joust-80.jpg', $resolved['thumbnail']);
        self::assertSame($searched, $resolved);
        self::assertSame($selected[0], $selected[1]);
    }
}
