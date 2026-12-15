<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\ProductTypes\ConfigInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Nebula\Grid\Model\Selection\GroupedChildProductSource;
use PHPUnit\Framework\TestCase;

/**
 * The grouped children picker offers what core's own grouped picker offers: the product types configured as
 * composable, a third-party one included, and only products without required custom options, which a shopper
 * could not add to the cart from the group.
 */
class GroupedChildProductSourceTest extends TestCase
{
    /** @var list<array{0: string, 1: mixed}> */
    private array $fieldFilters = [];

    private int $requiredOptionsFilters = 0;

    public function testTheSearchOffersTheConfiguredComposableTypes(): void
    {
        $this->source(['simple', 'virtual', 'downloadable', 'giftcard'])->search('', 1, 10, []);

        self::assertContains(['type_id', ['in' => ['simple', 'virtual', 'downloadable', 'giftcard']]], $this->fieldFilters);
    }

    public function testTheSearchLeavesOutProductsWithRequiredOptions(): void
    {
        $this->source(['simple'])->search('', 1, 10, []);

        self::assertSame(1, $this->requiredOptionsFilters);
    }

    /**
     * @param string[] $composableTypes
     * @return \Nebula\Grid\Model\Selection\GroupedChildProductSource
     */
    private function source(array $composableTypes): GroupedChildProductSource
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('addFieldToFilter')->willReturnCallback(function (string $field, mixed $condition) use ($collection) {
            $this->fieldFilters[] = [$field, $condition];

            return $collection;
        });
        $collection->method('addFilterByRequiredOptions')->willReturnCallback(function () use ($collection) {
            $this->requiredOptionsFilters++;

            return $collection;
        });
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getComposableTypes')->willReturn($composableTypes);

        return new GroupedChildProductSource(
            $factory,
            $this->createStub(ImageHelper::class),
            $this->createStub(UrlInterface::class),
            $config
        );
    }
}
