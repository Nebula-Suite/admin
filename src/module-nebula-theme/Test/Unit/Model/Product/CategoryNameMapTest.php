<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\OptionSource\CategoryPathOptions;
use Nebula\Theme\Model\Product\CategoryNameMap;

/**
 * The Categories column's data, and the two things it must not do: one query
 * per row, and reading the storefront index instead of the assignment table.
 */
class CategoryNameMapTest extends TestCase
{
    /** @var array<int, string> */
    private const NAMES = [2 => 'Default Category', 3 => 'Men', 4 => 'Tops', 5 => 'Sale'];

    /**
     * @param array<int, array{product_id: int, category_id: int}> $rows
     */
    private function map(array $rows, ?string &$table = null, ?int &$queries = null): CategoryNameMap
    {
        $queries = 0;

        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnCallback(
            function (string $from) use (&$table, $select): Select {
                $table = $from;
                return $select;
            }
        );
        $select->method('where')->willReturnSelf();

        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAll')->willReturnCallback(
            function () use ($rows, &$queries): array {
                $queries++;
                return $rows;
            }
        );

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $categories = $this->createStub(CategoryPathOptions::class);
        $categories->method('getNames')->willReturn(self::NAMES);

        return new CategoryNameMap($resource, $categories);
    }

    public function testEveryProductOnThePageIsResolvedInOneQuery(): void
    {
        $queries = null;
        $map = $this->map([
            ['product_id' => 1, 'category_id' => 3],
            ['product_id' => 1, 'category_id' => 4],
            ['product_id' => 2, 'category_id' => 5],
        ], $table, $queries);

        self::assertSame(
            [1 => ['Men', 'Tops'], 2 => ['Sale']],
            $map->forProducts([1, 2])
        );
        self::assertSame(1, $queries);
    }

    /**
     * The merchandiser rule, and the reason it applies here too: the index
     * omits disabled, out-of-stock and not-visible products, and at store 0
     * (which is where the product grid reads) there is no index table at all.
     */
    public function testItReadsTheAssignmentTableAndNotTheIndex(): void
    {
        $table = null;
        $this->map([], $table)->forProducts([1]);

        self::assertSame('catalog_category_product', $table);
    }

    /**
     * Assignments come back in whatever order the table yields. The names come
     * back in tree order, and that is the order the cell uses, so two rows
     * holding the same categories read identically.
     */
    public function testNamesComeOutInTreeOrderNotRowOrder(): void
    {
        $map = $this->map([
            ['product_id' => 1, 'category_id' => 5],
            ['product_id' => 1, 'category_id' => 3],
            ['product_id' => 1, 'category_id' => 2],
        ]);

        self::assertSame([1 => ['Default Category', 'Men', 'Sale']], $map->forProducts([1]));
    }

    /**
     * A row pointing at a category that no longer has a name (mid-delete, or a
     * broken path the tree repair has not reached) contributes nothing, so the
     * cell never renders a stray comma.
     */
    public function testAnAssignmentToAnUnknownCategoryIsDropped(): void
    {
        $map = $this->map([
            ['product_id' => 1, 'category_id' => 3],
            ['product_id' => 1, 'category_id' => 987],
        ]);

        self::assertSame([1 => ['Men']], $map->forProducts([1]));
    }

    public function testAnEmptyPageAsksTheDatabaseNothing(): void
    {
        $queries = null;
        $map = $this->map([['product_id' => 1, 'category_id' => 3]], $table, $queries);

        self::assertSame([], $map->forProducts([]));
        self::assertSame([], $map->forProducts([0]));
        self::assertSame(0, $queries);
    }
}
