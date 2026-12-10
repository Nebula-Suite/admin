<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;
use Nebula\Theme\Model\DataProvider\ProductProvider;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;
use Nebula\Theme\Model\Product\CategoryNameMap;

/**
 * The category filter on the product grid, and the guard it sits behind.
 *
 * Two things are pinned here that look like implementation detail and are not:
 *
 * WHICH TABLE. `addCategoriesFilter()` reads `catalog_category_product`, the
 * assignment table an admin writes to. `addCategoryFilter()` is one letter away
 * and means something else: category plus children, at the cost of a join, a
 * GROUP BY and an extra column on every row. Swapping one for the other changes
 * the result set and the row count with nothing failing, so the test names both.
 *
 * WHICH FILTERS. The loop this branch sits in derived a DB identifier straight
 * from the request. Guarantee 2 of GridRequestApplier says a request can only
 * filter on a declared column, and this provider was not keeping it.
 */
class ProductProviderCategoryFilterTest extends TestCase
{
    /** @var (Collection&MockObject)|null */
    private ?Collection $collection = null;

    private ?ProductProvider $provider = null;

    /**
     * The collection the provider under test will be handed. Built on demand
     * rather than in setUp so the one case that supplies its own does not carry
     * an unused mock.
     *
     * @return Collection&MockObject
     */
    private function collection(): Collection
    {
        if ($this->collection === null) {
            $this->collection = $this->createMock(Collection::class);
            $this->collection->method('addAttributeToSelect')->willReturnSelf();
            $this->collection->method('joinField')->willReturnSelf();
            $this->collection->method('setStoreId')->willReturnSelf();
            $this->collection->method('getIterator')->willReturn(new \ArrayIterator([]));
            $this->collection->method('getSize')->willReturn(0);
        }

        return $this->collection;
    }

    private function provider(): ProductProvider
    {
        if ($this->provider === null) {
            $factory = $this->createStub(CollectionFactory::class);
            $factory->method('create')->willReturn($this->collection());

            $this->provider = new ProductProvider(
                $factory,
                $this->createStub(Status::class),
                $this->createStub(Visibility::class),
                $this->createStub(ImageHelper::class),
                $this->createStub(EavConfig::class),
                new GridRequestApplier(),
                $this->createStub(CategoryNameMap::class),
                $this->categoryTree(),
                $this->createStub(LoggerInterface::class)
            );
        }

        return $this->provider;
    }


    /**
     * A tree where category 5 has two children. The filter is expected to ask
     * for the branch, not the node.
     */
    private function categoryTree(): CategoryPathOptions
    {
        $tree = $this->createStub(CategoryPathOptions::class);
        $tree->method('getSubtreeIds')->willReturnCallback(
            static fn (int $id): array => $id === 5 ? [5, 51, 52] : [$id]
        );

        return $tree;
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        return [
            'columns' => [
                'name' => ['filter' => 'text'],
                'category_id' => ['filter' => 'select'],
            ],
        ];
    }

    public function testACategoryIdBecomesAnAssignmentTableFilter(): void
    {
        $this->collection()->expects(self::once())
            ->method('addCategoriesFilter')
            ->with(['in' => [5, 51, 52]]);
        $this->collection()->expects(self::never())->method('addCategoryFilter');

        $this->provider()->getData($this->definition(), ['filters' => ['category_id' => '5']]);
    }

    /**
     * The behaviour a merchant reported: filtering on a top category showed
     * nothing, because the container itself holds no products. Measured on the
     * Luma data, 982 products sit under Men and none are assigned to Men.
     *
     * Magento does not solve this for us. Its own `addCategoryFilter()` gates
     * the roll-up on `is_anchor`, and Men and Women are non-anchor, so it
     * answers zero for exactly the categories that prompted the complaint.
     * The filter therefore ignores the flag: `is_anchor` decides what a
     * storefront category page displays, and an admin asking "what is under
     * this branch" is asking something else.
     */
    public function testFilteringOnABranchIncludesEverythingUnderIt(): void
    {
        $this->collection()->expects(self::once())
            ->method('addCategoriesFilter')
            ->with(['in' => [5, 51, 52]]);

        $this->provider()->getData($this->definition(), ['filters' => ['category_id' => '5']]);
    }

    /**
     * `category_id` is neither an EAV attribute nor a column on
     * `catalog_product_entity`. Left in the generic loop it reaches
     * `addFieldToFilter('category_id', …)` as an unknown column, which is a
     * dead admin page rather than an empty grid.
     */
    public function testTheCategoryFilterNeverReachesTheGenericLoop(): void
    {
        $this->collection()->expects(self::never())->method('addFieldToFilter');
        $this->collection()->expects(self::never())->method('addAttributeToFilter');

        $this->provider()->getData($this->definition(), ['filters' => ['category_id' => '5']]);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function refusedValues(): array
    {
        return [
            'empty'      => [''],
            'zero'       => ['0'],
            'negative'   => ['-1'],
            'text'       => ['tops'],
            'expression' => ['1 OR 1=1'],
            'array'      => [['5']],
            'null'       => [null],
        ];
    }

    /**
     * The value reaches a subquery. Anything that is not a category id is not a
     * filter that can mean anything, so it is dropped rather than passed on.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusedValues')]
    public function testAValueThatIsNotACategoryIdIsRefused(mixed $value): void
    {
        $this->collection()->expects(self::never())->method('addCategoriesFilter');

        $this->provider()->getData($this->definition(), ['filters' => ['category_id' => $value]]);
    }

    /**
     * Guarantee 2. `created_at` is a real column on the product table and is not
     * declared by this grid, so it is the filter that used to get through.
     */
    public function testAFilterOnAnUndeclaredColumnIsIgnored(): void
    {
        $this->collection()->expects(self::never())->method('addFieldToFilter');
        $this->collection()->expects(self::never())->method('addAttributeToFilter');
        $this->collection()->expects(self::never())->method('addCategoriesFilter');

        $this->provider()->getData($this->definition(), [
            'filters' => ['created_at' => '2026-01-01', 'entity_id' => '1'],
        ]);
    }

    /**
     * A grid that does not declare the column pays nothing: no filter, and no
     * category lookup for the page either.
     */
    public function testAGridWithoutTheColumnDoesNotFilterByCategory(): void
    {
        $this->collection()->expects(self::never())->method('addCategoriesFilter');

        $this->provider()->getData(
            ['columns' => ['name' => ['filter' => 'text']]],
            ['filters' => ['category_id' => '5']]
        );
    }

    /**
     * A collection that throws returns an empty grid and a log line. Before
     * this, the exception left the provider and took the admin page with it.
     */
    public function testABrokenQueryIsAFlaggedEmptyGridRatherThanADeadPage(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $collection = $this->createStub(Collection::class);
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('joinField')->willReturnSelf();
        $collection->method('setStoreId')->willReturnSelf();
        $collection->method('getIterator')->willThrowException(new \RuntimeException('Unknown column'));

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $provider = new ProductProvider(
            $factory,
            $this->createStub(Status::class),
            $this->createStub(Visibility::class),
            $this->createStub(ImageHelper::class),
            $this->createStub(EavConfig::class),
            new GridRequestApplier(),
            $this->createStub(CategoryNameMap::class),
            $this->categoryTree(),
            $logger
        );

        self::assertSame(
            ['items' => [], 'totalCount' => 0, 'error' => true],
            $provider->getData($this->definition(), [])
        );
    }
}
