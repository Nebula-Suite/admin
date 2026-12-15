<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Model\ResourceModel\Group\Collection;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManagerInterface;
use Nebula\Theme\Model\Selection\CustomerGroupSource;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * The shared half of the store setup record sources, through the customer group source.
 *
 * Pinned: a row's id is the value resolve() looks it up by, so a palette pin or recent stores
 * something that comes back; and id 0 is a real record (NOT LOGGED IN), not an empty value.
 */
class AbstractRecordSourceTest extends TestCase
{
    /** @var Collection&Stub */
    private Collection $collection;

    /** @var array<int, array{0: mixed, 1: mixed}> */
    private array $filters = [];

    private function source(): CustomerGroupSource
    {
        $this->collection = $this->createStub(Collection::class);
        $this->collection->method('addFieldToFilter')->willReturnCallback(
            function (mixed $field, mixed $condition): Collection {
                $this->filters[] = [$field, $condition];

                return $this->collection;
            }
        );
        $this->collection->method('getIterator')->willReturn(new \ArrayIterator([
            new DataObject(['customer_group_id' => '0', 'customer_group_code' => 'NOT LOGGED IN']),
            new DataObject(['customer_group_id' => '3', 'customer_group_code' => 'Retailer']),
        ]));

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('create')->willReturn($this->collection);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => '/admin/' . $route . '/id/' . $params['id'] . '/'
        );

        return new CustomerGroupSource($objectManager, $urlBuilder);
    }

    public function testResolveKeepsIdZeroAndDropsWhatIsNotAnId(): void
    {
        $this->source()->resolve(['0', '3', 'abc', '-1', '3', 7]);

        self::assertSame([['customer_group_id', ['in' => [0, 3, 7]]]], $this->filters);
    }

    public function testResolveWithNothingUsableQueriesNothing(): void
    {
        self::assertSame([], $this->source()->resolve(['', 'x']));
        self::assertSame([], $this->filters);
    }

    public function testRowsCarryTheIdTheyResolveByAndTheEditUrl(): void
    {
        $rows = $this->source()->resolve(['0', '3']);

        self::assertSame(
            [
                ['id' => 0, 'label' => 'NOT LOGGED IN', 'meta' => '', 'url' => '/admin/customer/group/edit/id/0/'],
                ['id' => 3, 'label' => 'Retailer', 'meta' => '', 'url' => '/admin/customer/group/edit/id/3/'],
            ],
            $rows
        );
    }

    public function testEachTermMustMatchASearchedColumn(): void
    {
        $this->source()->search('not  logged', 1, 5, ['2']);

        self::assertSame(
            [
                [['customer_group_code'], [['like' => '%not%']]],
                [['customer_group_code'], [['like' => '%logged%']]],
                ['customer_group_id', ['nin' => [2]]],
            ],
            $this->filters
        );
    }
}
