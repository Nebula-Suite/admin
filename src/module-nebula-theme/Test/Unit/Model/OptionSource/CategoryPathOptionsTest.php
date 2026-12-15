<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\OptionSource;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\FilterOptionSourceRegistryInterface;
use Nebula\Component\Api\V1\OptionSourceRegistryInterface;
use Nebula\Component\Model\OptionSourceResolver;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;

/**
 * The category filter's option list.
 *
 * One assertion here is not about this class at all: the labels have to survive
 * `OptionSourceResolver::toLabelMap()`, which is what the grid actually calls.
 * That method flattens nested options and strips padding whitespace, so a
 * source that expressed its hierarchy through nesting or indentation would
 * arrive at the dropdown as a flat list of ambiguous names, with nothing
 * failing anywhere. Building the hierarchy into the label text is the only
 * shape that comes out the other side, and the test pins that end to end.
 */
class CategoryPathOptionsTest extends TestCase
{
    /**
     * @param array<int, array{id: int, parent: int, name: string}> $rows
     */
    private function source(array $rows): CategoryPathOptions
    {
        $categories = [];
        foreach ($rows as $row) {
            $category = $this->createStub(Category::class);
            $category->method('getId')->willReturn($row['id']);
            $category->method('getParentId')->willReturn($row['parent']);
            $category->method('getName')->willReturn($row['name']);
            $categories[] = $category;
        }

        $collection = $this->createStub(Collection::class);
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('setOrder')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator($categories));

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        return new CategoryPathOptions($factory);
    }

    /**
     * The store root at level 1, two levels under it. Depth becomes text.
     */
    public function testANestedCategoryIsLabelledWithItsFullPath(): void
    {
        $source = $this->source([
            ['id' => 2, 'parent' => 1, 'name' => 'Default Category'],
            ['id' => 3, 'parent' => 2, 'name' => 'Men'],
            ['id' => 4, 'parent' => 3, 'name' => 'Tops'],
        ]);

        self::assertSame(
            [
                2 => 'Default Category',
                3 => 'Default Category / Men',
                4 => 'Default Category / Men / Tops',
            ],
            $source->getLabels()
        );
    }

    /**
     * The reason the path is in the label rather than in the nesting.
     */
    public function testTwoCategoriesOfTheSameNameStayDistinguishable(): void
    {
        $source = $this->source([
            ['id' => 2, 'parent' => 1, 'name' => 'Default Category'],
            ['id' => 3, 'parent' => 2, 'name' => 'Men'],
            ['id' => 4, 'parent' => 2, 'name' => 'Women'],
            ['id' => 5, 'parent' => 3, 'name' => 'Tops'],
            ['id' => 6, 'parent' => 4, 'name' => 'Tops'],
        ]);

        $labels = $source->getLabels();

        self::assertSame('Default Category / Men / Tops', $labels[5]);
        self::assertSame('Default Category / Women / Tops', $labels[6]);
        self::assertCount(5, array_unique($labels));
    }

    /**
     * The label map the grid renders is produced by the resolver, not by this
     * class. It flattens and it trims; neither may cost the path.
     */
    public function testTheLabelsSurviveTheResolverThatTheGridActuallyUses(): void
    {
        $source = $this->source([
            ['id' => 2, 'parent' => 1, 'name' => 'Default Category'],
            ['id' => 3, 'parent' => 2, 'name' => 'Men'],
            ['id' => 4, 'parent' => 3, 'name' => 'Tops'],
        ]);

        $filterRegistry = $this->createStub(FilterOptionSourceRegistryInterface::class);
        $filterRegistry->method('has')->willReturn(true);
        $filterRegistry->method('get')->willReturn($source);

        $resolver = new OptionSourceResolver(
            $this->createStub(OptionSourceRegistryInterface::class),
            $filterRegistry,
            $this->createStub(\Magento\Framework\ObjectManagerInterface::class)
        );

        self::assertSame(
            [
                '2' => 'Default Category',
                '3' => 'Default Category / Men',
                '4' => 'Default Category / Men / Tops',
            ],
            $resolver->toLabelMap('nebula.catalog.category_path')
        );
    }

    /**
     * A category whose parent is missing from the set (a broken path, which is
     * why FixCategoryTree exists) keeps its own name and its own children. It
     * loses its ancestry, not its place in the list: an admin who cannot filter
     * by a category that plainly exists reads that as the filter being broken.
     */
    public function testAnOrphanKeepsItsNameAndItsSubtree(): void
    {
        $source = $this->source([
            ['id' => 2, 'parent' => 1, 'name' => 'Default Category'],
            ['id' => 40, 'parent' => 999, 'name' => 'Salvaged'],
            ['id' => 41, 'parent' => 40, 'name' => 'Child'],
        ]);

        self::assertSame(
            [
                2 => 'Default Category',
                40 => 'Salvaged',
                41 => 'Salvaged / Child',
            ],
            $source->getLabels()
        );
    }

    /**
     * A cycle in the path column is merchant data, not a hypothetical. Without
     * the guard the walk recurses until the process dies, taking the product
     * grid with it.
     */
    public function testACycleTerminates(): void
    {
        $source = $this->source([
            ['id' => 10, 'parent' => 11, 'name' => 'A'],
            ['id' => 11, 'parent' => 10, 'name' => 'B'],
        ]);

        self::assertSame([], $source->getLabels());
    }

    public function testTheOptionArrayIsTheShapeASelectExpects(): void
    {
        $source = $this->source([
            ['id' => 2, 'parent' => 1, 'name' => 'Default Category'],
        ]);

        self::assertInstanceOf(OptionSourceInterface::class, $source);
        self::assertSame([['value' => '2', 'label' => 'Default Category']], $source->toOptionArray());
    }

    /**
     * The tree is walked once per request. The Categories column and the filter
     * dropdown both read it, and a second collection load for the second reader
     * is the N+1 this design exists to avoid.
     */
    public function testTheTreeIsLoadedOnce(): void
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('setOrder')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));

        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects(self::once())->method('create')->willReturn($collection);

        $source = new CategoryPathOptions($factory);
        $source->getLabels();
        $source->getLabels();
        $source->toOptionArray();
    }

    /**
     * What "in Women" means to the filter: the branch, not the node.
     */
    public function testASubtreeIsTheCategoryAndEverythingUnderIt(): void
    {
        $source = $this->source([
            ['id' => 2, 'parent' => 1, 'name' => 'Default Category'],
            ['id' => 20, 'parent' => 2, 'name' => 'Women'],
            ['id' => 21, 'parent' => 20, 'name' => 'Tops'],
            ['id' => 23, 'parent' => 21, 'name' => 'Jackets'],
            ['id' => 22, 'parent' => 20, 'name' => 'Bottoms'],
            ['id' => 11, 'parent' => 2, 'name' => 'Men'],
        ]);

        $ids = $source->getSubtreeIds(20);
        sort($ids);

        self::assertSame([20, 21, 22, 23], $ids);
    }

    public function testALeafIsItsOwnSubtree(): void
    {
        $source = $this->source([
            ['id' => 2, 'parent' => 1, 'name' => 'Default Category'],
            ['id' => 20, 'parent' => 2, 'name' => 'Women'],
        ]);

        self::assertSame([20], $source->getSubtreeIds(20));
    }

    /**
     * A filter on a category that has been deleted matches that id and nothing
     * else. Returning every id, or none, would both be wrong: one shows the
     * whole catalogue, the other hides that a filter is applied at all.
     */
    public function testAnUnknownIdIsItsOwnSubtree(): void
    {
        self::assertSame([99999], $this->source([])->getSubtreeIds(99999));
    }

    /**
     * The same cycle that would hang the label walk would hang this one.
     */
    public function testASubtreeWalkTerminatesOnACycle(): void
    {
        $source = $this->source([
            ['id' => 10, 'parent' => 11, 'name' => 'A'],
            ['id' => 11, 'parent' => 10, 'name' => 'B'],
        ]);

        $ids = $source->getSubtreeIds(10);
        sort($ids);

        self::assertSame([10, 11], $ids);
    }
}
