<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\DataProvider;

use Magento\Framework\DataObject;
use Magento\Sales\Model\ResourceModel\Order\Status\Collection as StatusCollection;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;
use Magento\Sales\Model\ResourceModel\Status\Collection as StatusStateCollection;
use Magento\Sales\Model\ResourceModel\Status\CollectionFactory as StatusStateCollectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Grid\Model\DataProvider\GridRequestApplier;
use Nebula\Theme\Model\DataProvider\OrderStatusGridProvider;

/**
 * Depth on one grid provider rather than presence on all of them, and this one because it does the
 * most of its own work: it aggregates a second collection into a column, and it applies filtering,
 * search and sorting itself rather than delegating them.
 *
 * That last part is the security-relevant half. Filter keys and the sort key arrive from the request
 * and become DB identifiers, so the allowlists are the only thing between a crafted request and a
 * column the grid never declared. `GridRequestApplier` exists because seven providers each carried
 * their own copy of that check and one of them was wrong; this provider still applies its own,
 * which is why the allowlists are asserted here rather than assumed.
 *
 * The aggregation is where correctness rather than safety lives. One row per status, with the
 * assigned states folded into a column — a status assigned to the same state twice, which the join
 * table permits, must not render as a repeated chip.
 */
class OrderStatusGridProviderTest extends TestCase
{
    /** @var list<array{0: mixed, 1: mixed}> */
    private array $filters = [];

    /** @var list<array{0: string, 1: string}> */
    private array $orders = [];

    private int $pageSizeCalls = 0;

    /**
     * Only the two declared columns can be filtered on. A filter key becomes a DB identifier, so an
     * undeclared one is either an error the merchant cannot cause or a column the grid was never
     * meant to expose.
     *
     * @param string $field
     */
    #[DataProvider('undeclaredFilterProvider')]
    public function testAFilterOnAnUndeclaredColumnIsIgnored(string $field): void
    {
        $this->provider()->getData([], ['filters' => [$field => 'x']]);

        $this->assertSame([], $this->filters, 'Nothing outside the allowlist may reach the collection.');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function undeclaredFilterProvider(): array
    {
        return [
            'a column of the same table' => ['status_id'],
            'a column of another table' => ['customer_email'],
            'an expression' => ['1=1'],
            'an empty key' => [''],
        ];
    }

    /**
     * @param string $field
     */
    #[DataProvider('declaredFilterProvider')]
    public function testADeclaredColumnIsFilteredAsAPartialMatch(string $field): void
    {
        $this->provider()->getData([], ['filters' => [$field => 'proc']]);

        $this->assertSame([[$field, ['like' => '%proc%']]], $this->filters);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function declaredFilterProvider(): array
    {
        return [
            'status' => ['status'],
            'label' => ['label'],
        ];
    }

    /**
     * An empty filter is not a filter. A grid posts every filter field it renders, so a blank one
     * arrives on the request that clears it, and `LIKE '%%'` would match every row while looking
     * like a filter was applied.
     *
     * @param mixed $value
     */
    #[DataProvider('emptyFilterValueProvider')]
    public function testAFilterWithNoValueIsIgnored(mixed $value): void
    {
        $this->provider()->getData([], ['filters' => ['status' => $value]]);

        $this->assertSame([], $this->filters);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function emptyFilterValueProvider(): array
    {
        return [
            'an empty string' => [''],
            'null' => [null],
        ];
    }

    /**
     * Search spans both visible columns, because a merchant typing "processing" does not know
     * whether they are typing a code or a label.
     */
    public function testSearchMatchesEitherColumn(): void
    {
        $this->provider()->getData([], ['search' => '  proc  ']);

        $this->assertSame(
            [[['status', 'label'], [['like' => '%proc%'], ['like' => '%proc%']]]],
            $this->filters,
            'One OR filter across both columns, with the term trimmed.'
        );
    }

    /**
     * @param string $search
     */
    #[DataProvider('emptySearchProvider')]
    public function testASearchWithNothingInItIsIgnored(string $search): void
    {
        $this->provider()->getData([], ['search' => $search]);

        $this->assertSame([], $this->filters);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function emptySearchProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
        ];
    }

    /**
     * The sort key is an allowlist for the same reason the filter keys are: it becomes an
     * identifier in an ORDER BY.
     *
     * @param string $sort
     */
    #[DataProvider('undeclaredSortProvider')]
    public function testSortingByAnUndeclaredColumnIsIgnored(string $sort): void
    {
        $this->provider()->getData([], ['sort' => $sort]);

        $this->assertSame([], $this->orders);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function undeclaredSortProvider(): array
    {
        return [
            'a column of the same table' => ['status_id'],
            'an injection attempt' => ['status; DROP TABLE x'],
            'nothing' => [''],
        ];
    }

    /**
     * The direction is normalised to one of two words rather than passed through, so a request
     * cannot append anything to the ORDER BY.
     *
     * @param mixed $requested
     */
    #[DataProvider('sortDirectionProvider')]
    public function testTheSortDirectionIsNormalisedToOneOfTwoWords(mixed $requested, string $expected): void
    {
        $this->provider()->getData([], ['sort' => 'label', 'sortDir' => $requested]);

        $this->assertSame([['label', $expected]], $this->orders);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function sortDirectionProvider(): array
    {
        return [
            'descending' => ['DESC', 'DESC'],
            'descending, lower case' => ['desc', 'DESC'],
            'ascending' => ['ASC', 'ASC'],
            'unset defaults to ascending' => [null, 'ASC'],
            'anything else is ascending' => ['DESC; DROP TABLE x', 'ASC'],
            'empty' => ['', 'ASC'],
        ];
    }

    /**
     * The total is the unpaged count, because it is what the pager renders as "of N". Counting
     * after paging would report the page size as the total and collapse the pager to one page.
     */
    public function testTheTotalIsCountedBeforeThePageIsApplied(): void
    {
        $result = $this->provider(total: 57)->getData([], ['pageSize' => 20]);

        $this->assertSame(57, $result['totalCount']);
        $this->assertSame(1, $this->pageSizeCalls, 'And the page is applied, once.');
    }

    /**
     * One row per status, with its assigned states folded into a column. The stock grid joins the
     * assignment table and repeats a status once per state, which is what this provider exists to
     * avoid.
     */
    public function testEachStatusIsOneRowCarryingItsAssignedStates(): void
    {
        $result = $this->provider(
            statuses: [
                new DataObject(['status' => 'processing', 'label' => 'Processing']),
                new DataObject(['status' => 'complete', 'label' => 'Complete']),
            ],
            assignments: [
                new DataObject(['status' => 'processing', 'state' => 'new']),
                new DataObject(['status' => 'processing', 'state' => 'processing']),
                new DataObject(['status' => 'complete', 'state' => 'complete']),
            ]
        )->getData([]);

        $this->assertCount(2, $result['items']);
        $this->assertSame('New, Processing', $result['items'][0]['states']);
        $this->assertSame(
            [
                ['state' => 'new', 'title' => 'New'],
                ['state' => 'processing', 'title' => 'Processing'],
            ],
            $result['items'][0]['states_list'],
            'The flat string is for export; the list drives the chips and the per-state unassign.'
        );
        $this->assertSame('Complete', $result['items'][1]['states']);
    }

    /**
     * State codes are snake_case in the database and title case on the screen.
     *
     * @param string $state
     */
    #[DataProvider('stateTitleProvider')]
    public function testAStateCodeIsRenderedAsATitle(string $state, string $expected): void
    {
        $result = $this->provider(
            statuses: [new DataObject(['status' => 'x'])],
            assignments: [new DataObject(['status' => 'x', 'state' => $state])]
        )->getData([]);

        $this->assertSame($expected, $result['items'][0]['states']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function stateTitleProvider(): array
    {
        return [
            'one word' => ['complete', 'Complete'],
            'two words' => ['payment_review', 'Payment Review'],
            'three words' => ['pending_payment_review', 'Pending Payment Review'],
        ];
    }

    /**
     * The assignment table has no unique constraint across the pair, so the same state can be
     * assigned twice. A repeated chip in a cell reads as a data-entry mistake the merchant cannot
     * find or undo.
     */
    public function testAStateAssignedTwiceIsListedOnce(): void
    {
        $result = $this->provider(
            statuses: [new DataObject(['status' => 'processing'])],
            assignments: [
                new DataObject(['status' => 'processing', 'state' => 'new']),
                new DataObject(['status' => 'processing', 'state' => 'new']),
            ]
        )->getData([]);

        $this->assertSame('New', $result['items'][0]['states']);
        $this->assertCount(1, $result['items'][0]['states_list']);
    }

    /**
     * An assignment row with no state is skipped rather than rendered as an empty chip.
     */
    public function testAnAssignmentWithNoStateIsSkipped(): void
    {
        $result = $this->provider(
            statuses: [new DataObject(['status' => 'processing'])],
            assignments: [
                new DataObject(['status' => 'processing', 'state' => '']),
                new DataObject(['status' => 'processing', 'state' => 'new']),
            ]
        )->getData([]);

        $this->assertSame('New', $result['items'][0]['states']);
    }

    /**
     * A status assigned to nothing is still a status. It is the state every newly created custom
     * status is in, and dropping it would hide the row the merchant just made.
     */
    public function testAStatusWithNoAssignedStatesStillRenders(): void
    {
        $result = $this->provider(
            statuses: [new DataObject(['status' => 'orphan', 'label' => 'Orphan'])],
            assignments: []
        )->getData([]);

        $this->assertCount(1, $result['items']);
        $this->assertSame('', $result['items'][0]['states']);
        $this->assertSame([], $result['items'][0]['states_list']);
    }

    public function testAGridWithNoRowsIsAnEmptyResultRatherThanAnError(): void
    {
        $this->assertSame(['items' => [], 'totalCount' => 0], $this->provider()->getData([]));
    }

    /**
     * @param list<DataObject> $statuses
     * @param list<DataObject> $assignments
     */
    private function provider(
        array $statuses = [],
        array $assignments = [],
        int $total = 0
    ): OrderStatusGridProvider {
        $statusCollection = $this->createStub(StatusCollection::class);
        $statusCollection->method('addFieldToFilter')->willReturnCallback(
            function (mixed $field, mixed $condition) use ($statusCollection): StatusCollection {
                $this->filters[] = [$field, $condition];

                return $statusCollection;
            }
        );
        $statusCollection->method('setOrder')->willReturnCallback(
            function (string $field, string $direction) use ($statusCollection): StatusCollection {
                $this->orders[] = [$field, $direction];

                return $statusCollection;
            }
        );
        $statusCollection->method('getSize')->willReturn($total);
        $statusCollection->method('getIterator')->willReturn(new \ArrayIterator($statuses));

        $statusFactory = $this->createStub(StatusCollectionFactory::class);
        $statusFactory->method('create')->willReturn($statusCollection);

        $assignmentCollection = $this->createStub(StatusStateCollection::class);
        $assignmentCollection->method('getIterator')->willReturn(new \ArrayIterator($assignments));

        $assignmentFactory = $this->createStub(StatusStateCollectionFactory::class);
        $assignmentFactory->method('create')->willReturn($assignmentCollection);

        $applier = $this->createStub(GridRequestApplier::class);
        $applier->method('applyPaging')->willReturnCallback(
            function (): void {
                $this->pageSizeCalls++;
            }
        );

        return new OrderStatusGridProvider($statusFactory, $assignmentFactory, $applier);
    }
}
