<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Nebula\Grid\Model\Selection\ProductSource;
use PHPUnit\Framework\TestCase;

/**
 * A picker for grouped children or bundle selections must only offer the product kinds core accepts there.
 */
class ProductSourceTypeFilterTest extends TestCase
{
    /** @var list<array{0: string, 1: mixed}> */
    private array $fieldFilters = [];

    public function testASourceWithAllowedTypesFiltersTheSearchToThem(): void
    {
        $this->source(['simple', 'virtual'])->search('', 1, 10, []);

        self::assertContains(['type_id', ['in' => ['simple', 'virtual']]], $this->fieldFilters);
    }

    public function testASourceWithoutAllowedTypesSearchesEveryType(): void
    {
        $this->source([])->search('', 1, 10, []);

        self::assertSame([], array_filter($this->fieldFilters, static fn (array $f) => $f[0] === 'type_id'));
    }

    /**
     * @param string[] $allowedTypes
     * @return \Nebula\Grid\Model\Selection\ProductSource
     */
    private function source(array $allowedTypes): ProductSource
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('addFieldToFilter')->willReturnCallback(function (string $field, mixed $condition) use ($collection) {
            $this->fieldFilters[] = [$field, $condition];

            return $collection;
        });
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        return new ProductSource(
            $factory,
            $this->createStub(ImageHelper::class),
            $this->createStub(UrlInterface::class),
            $allowedTypes
        );
    }
}
