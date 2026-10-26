<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Merchandiser\Model\Search\SeedCandidates;

/**
 * What "near this category" resolves to, and the two ways of getting it wrong:
 * a prefix LIKE that swallows a sibling with a longer id, and a branch rooted at
 * a store root, which is the whole catalogue wearing a narrower label.
 */
class SeedCandidatesTest extends TestCase
{
    private AdapterInterface&MockObject $connection;

    /** @var list<string> every WHERE this test's selects were given, the category lookup included */
    private array $wheres = [];

    private SeedCandidates $candidates;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('quoteInto')
            ->willReturnCallback(static fn (string $text, $value): string => str_replace(
                '?',
                "'" . $value . "'",
                $text
            ));
        $this->connection->method('select')->willReturnCallback(fn (): Select => $this->select());

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $this->candidates = new SeedCandidates($resource);
    }

    public function testSubcategoriesMatchTheSubtreeAndNotASiblingWithALongerId(): void
    {
        $this->category(path: '1/2/3', level: 2);
        $this->connection->expects(self::once())->method('fetchCol')->willReturn(['4', '5', '6']);

        self::assertSame([4, 5, 6], $this->candidates->subcategories(3));
        self::assertSame("cce.path LIKE '1/2/3/%'", end($this->wheres));
    }

    /** A category whose row is gone has no neighbourhood, and asking for one is not an error. */
    public function testAnUnknownCategoryHasNoCandidates(): void
    {
        $this->category(path: null, level: 0);
        $this->connection->expects(self::never())->method('fetchCol');

        self::assertSame([], $this->candidates->subcategories(9999));
        self::assertSame([], $this->candidates->branch(9999));
    }

    /**
     * The branch is the parent's whole subtree, parent included: the rest of a
     * range lives in the sibling categories, not usually on the parent itself.
     */
    public function testTheBranchIsTheParentSubtreeIncludingTheParent(): void
    {
        $this->category(path: '1/2/7/8', level: 3);
        $this->connection->expects(self::once())->method('fetchCol')->willReturn(['10', '11']);

        self::assertSame([10, 11], $this->candidates->branch(8));
        self::assertSame("cce.path LIKE '1/2/7/%' OR cce.path = '1/2/7'", end($this->wheres));
    }

    /**
     * A top-level category's parent is a store root, whose subtree is every
     * product in the store. Returning it would seed the picker with the whole
     * catalogue under a notice claiming it was the surrounding categories.
     */
    public function testABranchRootedAtAStoreRootIsRefusedRatherThanLabelledWrongly(): void
    {
        $this->category(path: '1/2/37', level: 2);
        $this->connection->expects(self::never())->method('fetchCol');

        self::assertSame([], $this->candidates->branch(37));
    }

    public function testAStoreRootHasNoBranchEither(): void
    {
        $this->category(path: '1/2', level: 1);
        $this->connection->expects(self::never())->method('fetchCol');

        self::assertSame([], $this->candidates->branch(2));
    }

    /** The picker asks for both neighbourhoods per page; the category row is read once. */
    public function testTheCategoryRowIsReadOncePerCategory(): void
    {
        $this->connection->expects(self::once())->method('fetchRow')
            ->willReturn(['path' => '1/2/3/4', 'level' => 3]);
        $this->connection->method('fetchCol')->willReturn([]);

        $this->candidates->subcategories(4);
        $this->candidates->branch(4);
        $this->candidates->subcategories(4);
    }

    private function category(?string $path, int $level): void
    {
        $this->connection->method('fetchRow')->willReturn(
            $path === null ? false : ['path' => $path, 'level' => $level]
        );
    }

    /**
     * A Select that records the WHERE it is given and otherwise chains. The
     * query under test is a string this class builds by hand, so what it builds
     * is the thing worth asserting.
     */
    private function select(): Select
    {
        $select = $this->createStub(Select::class);
        $select->method('distinct')->willReturnSelf();
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();
        $select->method('where')->willReturnCallback(
            function (string $where) use ($select): Select {
                $this->wheres[] = $where;

                return $select;
            }
        );

        return $select;
    }
}
