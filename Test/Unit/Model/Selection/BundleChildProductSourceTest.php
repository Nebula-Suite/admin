<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\ProductTypes\ConfigInterface;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Nebula\Grid\Model\Selection\BundleChildProductSource;
use PHPUnit\Framework\TestCase;

/**
 * The bundle selection picker offers what core's own bundle picker offers: the selection types the bundle type is
 * configured to allow, and only products without required custom options. Core's option collection hides such a
 * product, so one added here would vanish from the builder after the save.
 */
class BundleChildProductSourceTest extends TestCase
{
    /** @var list<array{0: string, 1: mixed}> */
    private array $fieldFilters = [];

    private int $requiredOptionsFilters = 0;

    public function testTheSearchOffersTheBundleTypesConfiguredSelectionTypes(): void
    {
        $this->source(['simple' => 'simple', 'virtual' => 'virtual', 'giftcard' => 'giftcard'])->search('', 1, 10, []);

        self::assertContains(['type_id', ['in' => ['simple', 'virtual', 'giftcard']]], $this->fieldFilters);
    }

    public function testTheSearchLeavesOutProductsWithRequiredOptions(): void
    {
        $this->source(['simple'])->search('', 1, 10, []);

        self::assertSame(1, $this->requiredOptionsFilters);
    }

    /**
     * @param array<string, string> $selectionTypes
     * @return \Nebula\Grid\Model\Selection\BundleChildProductSource
     */
    private function source(array $selectionTypes): BundleChildProductSource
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
        $config->method('getType')->willReturnMap([['bundle', ['allowed_selection_types' => $selectionTypes]]]);

        return new BundleChildProductSource(
            $factory,
            $this->createStub(ImageHelper::class),
            $this->createStub(UrlInterface::class),
            $config
        );
    }
}
