<?php

declare(strict_types=1);

namespace Nebula\System\Test\Unit\Block\Adminhtml\Bulk;

use Magento\AsynchronousOperations\Model\Operation\Details as OperationDetails;
use Magento\AsynchronousOperations\Model\ResourceModel\Bulk\CollectionFactory as BulkCollectionFactory;
use Magento\AsynchronousOperations\Ui\Component\DataProvider\Operation\Failed\SearchResultFactory as FailedFactory;
use Magento\AsynchronousOperations\Ui\Component\DataProvider\Operation\Retriable\SearchResultFactory as RetriableFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\DataObject;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\Framework\View\Element\Template\Context;
use PHPUnit\Framework\TestCase;
use Nebula\System\Block\Adminhtml\Bulk\Details;

/**
 * Action (bulk) details.
 *
 * The summary sentence is the whole page in one line and it has three states
 * that read very differently: nothing has run yet, some succeeded, some failed.
 * Getting the first one wrong is the notable case — a queued bulk whose counts
 * are all zero must say "Pending, in queue..." and not "0 items selected for
 * mass update", which reads as a bulk that did nothing.
 *
 * The other test worth having is the empty lookup. `getFirstItem()` on an empty
 * collection returns a populated-looking object rather than null, so a missing
 * uuid has to be detected deliberately or the page renders a details view for a
 * bulk that does not exist.
 */
class DetailsTest extends TestCase
{
    /**
     * @param array<string, int>          $counts
     * @param array<string, mixed>|null   $bulkRow    null → no matching bulk
     * @param list<array<string, mixed>>  $retriable
     * @param list<array<string, mixed>>  $failed
     */
    private function block(
        array $counts = [],
        ?array $bulkRow = null,
        string $uuid = 'abc-123',
        array $retriable = [],
        array $failed = []
    ): Details {
        $collection = new class ($bulkRow) {
            /** @param array<string, mixed>|null $row */
            public function __construct(private ?array $row)
            {
            }

            public function addFieldToFilter(string $field, mixed $value): self
            {
                return $this;
            }

            public function getFirstItem(): DataObject
            {
                // What the real collection does when nothing matches: an empty
                // object, not null.
                return new DataObject($this->row ?? []);
            }
        };
        $bulkFactory = $this->createStub(BulkCollectionFactory::class);
        $bulkFactory->method('create')->willReturn($collection);

        $details = $this->createStub(OperationDetails::class);
        $details->method('getDetails')->willReturn($counts + [
            'operations_total' => 0,
            'operations_successful' => 0,
            'operations_failed' => 0,
        ]);

        $searchResult = static fn (array $rows): object => new class ($rows) {
            /** @param list<array<string, mixed>> $rows */
            public function __construct(private array $rows)
            {
            }

            /** @return list<DataObject> */
            public function getItems(): array
            {
                return array_map(static fn (array $r): DataObject => new DataObject($r), $this->rows);
            }
        };

        $retriableFactory = $this->createStub(RetriableFactory::class);
        $retriableFactory->method('create')->willReturn($searchResult($retriable));

        $failedFactory = $this->createStub(FailedFactory::class);
        $failedFactory->method('create')->willReturn($searchResult($failed));

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($uuid);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        return (new UnitObjectManagerHelper($this))->getObject(Details::class, [
            'context' => $context,
            'bulkCollectionFactory' => $bulkFactory,
            'operationDetails' => $details,
            'retriableFactory' => $retriableFactory,
            'failedFactory' => $failedFactory,
        ]);
    }

    /**
     * A bulk sitting in the queue has run nothing, so every count is zero.
     * "0 items selected for mass update" would read as a bulk that did nothing.
     */
    public function testAQueuedBulkSaysItIsPending(): void
    {
        $summary = $this->block(['operations_total' => 5])->getSummary();

        $this->assertSame('Pending, in queue...', (string) $summary);
    }

    public function testAFullySuccessfulBulkCountsOnlySuccesses(): void
    {
        $summary = (string) $this->block([
            'operations_total' => 5,
            'operations_successful' => 5,
        ])->getSummary();

        $this->assertStringContainsString('5 items selected for mass update', $summary);
        $this->assertStringContainsString('5 successfully updated', $summary);
        $this->assertStringNotContainsString('failed to update', $summary);
    }

    public function testAFullyFailedBulkCountsOnlyFailures(): void
    {
        $summary = (string) $this->block([
            'operations_total' => 5,
            'operations_failed' => 5,
        ])->getSummary();

        $this->assertStringContainsString('5 failed to update', $summary);
        $this->assertStringNotContainsString('successfully updated', $summary);
    }

    public function testAPartlyFailedBulkReportsBoth(): void
    {
        $summary = (string) $this->block([
            'operations_total' => 5,
            'operations_successful' => 3,
            'operations_failed' => 2,
        ])->getSummary();

        $this->assertStringContainsString('5 items selected for mass update', $summary);
        $this->assertStringContainsString('3 successfully updated', $summary);
        $this->assertStringContainsString('2 failed to update', $summary);
    }

    /**
     * `getFirstItem()` hands back an empty object rather than null, so without
     * the explicit check the page renders details for a bulk that is not there.
     */
    public function testAUuidThatMatchesNothingYieldsNoBulk(): void
    {
        $this->assertSame([], $this->block()->getBulk());
    }

    /**
     * The case the guard is actually for. An empty object would come back as an
     * empty array on its own, so what has to be caught is an item that carries
     * data but no identity — a model with `_construct` defaults, or a partial
     * row. Without the check the page renders those defaults as a real bulk.
     */
    public function testAnItemWithDataButNoIdentityIsTreatedAsAbsent(): void
    {
        $this->assertSame([], $this->block([], ['description' => 'leftover defaults'])->getBulk());
    }

    public function testAMatchingBulkIsReturnedAsARow(): void
    {
        $row = ['uuid' => 'abc-123', 'description' => 'Update attributes', 'user_id' => 1];

        $this->assertSame($row, $this->block([], $row)->getBulk());
    }

    /** No uuid in the route: nothing to look up, and no query worth running. */
    public function testAMissingUuidShortCircuits(): void
    {
        $block = $this->block([], ['uuid' => 'abc-123'], '');

        $this->assertSame('', $block->getBulkUuid());
        $this->assertSame([], $block->getBulk());
    }

    public function testRetriableAndFailedOperationsComeBackAsPlainRows(): void
    {
        $block = $this->block(
            [],
            null,
            'abc-123',
            [['error_code' => 1234, 'operations_count' => 3]],
            [['operation_id' => 9, 'result_message' => 'nope']]
        );

        $this->assertSame([['error_code' => 1234, 'operations_count' => 3]], $block->getRetriableRows());
        $this->assertSame([['operation_id' => 9, 'result_message' => 'nope']], $block->getFailedRows());
    }

    public function testTheRetriableListIsEmptyWhenNothingCanBeRetried(): void
    {
        $this->assertSame([], $this->block()->getRetriableRows());
    }
}
