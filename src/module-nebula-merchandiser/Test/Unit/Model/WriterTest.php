<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Config;
use Nebula\Merchandiser\Model\Assignment\Writer;

/**
 * The rule under test is one sentence: a product is removed only when the diff
 * names it. The tab this replaces inferred removal from absence and deleted 247
 * of a category's 347 assignments on a save that changed its name.
 */
class WriterTest extends TestCase
{
    private AdapterInterface&MockObject $connection;
    private Reader&Stub $reader;
    private Config&Stub $config;
    private Writer $writer;

    protected function setUp(): void
    {
        // The connection is the only real mock: what this class must be held to
        // is which statements it issues. Everything else is a stub.
        $this->connection = $this->createMock(AdapterInterface::class);

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $this->reader = $this->createStub(Reader::class);
        $this->reader->method('count')->willReturn(347);

        $this->config = $this->createStub(Config::class);
        $this->config->method('addsToTop')->willReturn(true);

        $indexer = $this->createStub(IndexerInterface::class);
        $indexer->method('isScheduled')->willReturn(false);
        $registry = $this->createStub(IndexerRegistry::class);
        $registry->method('get')->willReturn($indexer);

        $this->writer = new Writer(
            $resource,
            $this->reader,
            $registry,
            $this->config,
            $this->createStub(LoggerInterface::class),
            $this->createStub(StoreOrderInterface::class)
        );
    }

    /**
     * `place` exists because the caller often cannot know where "the top" is.
     * The category tab shows one filtered page of a category, so the extremes
     * have to come from the assignment table, read inside the transaction that
     * writes.
     */
    public function testPlaceReadsTheCategorySExtremesRatherThanTrustingTheCaller(): void
    {
        $this->reader->method('positions')->willReturn([1 => 5, 2 => 6, 3 => 7]);
        $this->connection->expects(self::never())->method('delete');
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with(
                'catalog_category_product',
                [['category_id' => 8, 'product_id' => 99, 'position' => 4]],
                ['position']
            );

        $this->writer->apply(8, ['place' => [99]]);
    }

    /** Adding to the bottom is the same read, from the other end. */
    public function testPlaceGoesBelowTheLastProductWhenAddToTopIsOff(): void
    {
        $writer = $this->writerAddingToBottom([1 => 5, 2 => 6, 3 => 7]);
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with(
                'catalog_category_product',
                [['category_id' => 8, 'product_id' => 99, 'position' => 8]],
                ['position']
            );

        $writer->apply(8, ['place' => [99]]);
    }

    /**
     * Picking A then B leaves A above B. Handing both the same "min - 1" would
     * put them in the category backwards from the order they were chosen in.
     */
    public function testSeveralPlacedProductsKeepThePickOrder(): void
    {
        $this->reader->method('positions')->willReturn([1 => 5]);
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with(
                'catalog_category_product',
                [
                    ['category_id' => 8, 'product_id' => 41, 'position' => 3],
                    ['category_id' => 8, 'product_id' => 42, 'position' => 4],
                ],
                ['position']
            );

        $this->writer->apply(8, ['place' => [41, 42]]);
    }

    /**
     * "Add" on something already in the category is a no-op, not a jump to the
     * top: a merchant clicking it twice should not see the row move.
     */
    public function testPlacingAProductAlreadyInTheCategoryMovesNothing(): void
    {
        $this->reader->method('positions')->willReturn([99 => 5]);
        $this->connection->expects(self::never())->method('insertOnDuplicate');
        $this->connection->expects(self::never())->method('delete');

        $this->writer->apply(8, ['place' => [99]]);
    }

    /** An empty category has no extremes to read, and must still take a product. */
    public function testPlaceIntoAnEmptyCategoryStartsTheSequence(): void
    {
        $this->reader->method('positions')->willReturn([]);
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with(
                'catalog_category_product',
                [['category_id' => 8, 'product_id' => 99, 'position' => 0]],
                ['position']
            );

        $this->writer->apply(8, ['place' => [99]]);
    }

    /** Removal still wins over any placement of the same product in one diff. */
    public function testRemovalStillBeatsAPlacementOfTheSameProduct(): void
    {
        $this->reader->method('positions')->willReturn([1 => 5]);
        $this->connection->expects(self::once())->method('delete');
        $this->connection->expects(self::never())->method('insertOnDuplicate');

        $this->writer->apply(8, ['place' => [99], 'removed' => [99]]);
    }

    public function testMovingProductsNeverDeletesAnything(): void
    {
        $this->connection->expects(self::never())->method('delete');
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with(
                'catalog_category_product',
                [
                    ['category_id' => 8, 'product_id' => 1, 'position' => 0],
                    ['category_id' => 8, 'product_id' => 2, 'position' => 1],
                ],
                ['position']
            );

        $result = $this->writer->apply(8, ['moved' => [1 => 0, 2 => 1]]);

        self::assertSame(['written' => 2, 'removed' => 0, 'total' => 347], $result);
    }

    public function testOnlyTheProductsNamedInRemovedAreDeleted(): void
    {
        $this->connection->expects(self::once())
            ->method('delete')
            ->with('catalog_category_product', [
                'category_id = ?' => 8,
                'product_id IN (?)' => [42],
            ]);

        $result = $this->writer->apply(8, ['removed' => [42]]);

        self::assertSame(1, $result['removed']);
    }

    public function testRemovalBeatsPlacementWhenADiffContradictsItself(): void
    {
        $this->connection->expects(self::once())->method('delete');
        $this->connection->expects(self::never())->method('insertOnDuplicate');

        $result = $this->writer->apply(8, ['moved' => [42 => 3], 'removed' => [42]]);

        self::assertSame(['written' => 0, 'removed' => 1, 'total' => 347], $result);
    }

    public function testAnEmptyDiffTouchesNothingAtAll(): void
    {
        $this->connection->expects(self::never())->method('beginTransaction');
        $this->connection->expects(self::never())->method('delete');
        $this->connection->expects(self::never())->method('insertOnDuplicate');

        self::assertSame(['written' => 0, 'removed' => 0, 'total' => 347], $this->writer->apply(8, []));
    }

    public function testAddedAndMovedLandInOneUpsert(): void
    {
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with('catalog_category_product', self::countOf(3), ['position']);

        $result = $this->writer->apply(8, ['moved' => [1 => 0], 'added' => [7 => 1, 9 => 2]]);

        self::assertSame(3, $result['written']);
    }

    public function testRubbishIdsAreDroppedRatherThanWrittenAsZero(): void
    {
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with('catalog_category_product', [
                ['category_id' => 8, 'product_id' => 5, 'position' => 2],
            ], ['position']);

        $result = $this->writer->apply(8, ['moved' => [0 => 1, -3 => 1, 'x' => 4, 5 => 2]]);

        self::assertSame(1, $result['written']);
    }

    /**
     * `position` is a signed int and negative values are ordinary: Luma's sample
     * category 8 runs from -339. This test used to assert the opposite — that
     * negatives were clamped to 0 — and was asserting a bug. Clamping folded
     * every negative onto 0, which sorts *after* the rest of such a category, so
     * reordering the top of page 1 quietly sent both products to the bottom.
     * The end-to-end suite caught it; this pins it.
     */
    public function testNegativePositionsAreStoredAsGiven(): void
    {
        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with('catalog_category_product', [
                ['category_id' => 8, 'product_id' => 5, 'position' => -333],
                ['category_id' => 8, 'product_id' => 6, 'position' => -332],
            ], ['position']);

        $this->writer->apply(8, ['moved' => [5 => -333, 6 => -332]]);
    }

    public function testAFailedWriteRollsBackAndReportsFailure(): void
    {
        $this->connection->method('insertOnDuplicate')
            ->willThrowException(new \RuntimeException('deadlock'));
        $this->connection->expects(self::once())->method('rollBack');
        $this->connection->expects(self::never())->method('commit');

        $this->expectException(LocalizedException::class);
        $this->writer->apply(8, ['moved' => [1 => 0]]);
    }

    public function testSavingWithoutACategoryIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        $this->writer->apply(0, ['moved' => [1 => 0]]);
    }

    public function testNormaliseRewritesPositionsAsADenseSequenceInCurrentOrder(): void
    {
        $this->reader->method('scopedPositions')->willReturn([11 => 0, 22 => 0, 33 => 7]);

        $this->connection->expects(self::once())
            ->method('insertOnDuplicate')
            ->with('catalog_category_product', [
                ['category_id' => 8, 'product_id' => 11, 'position' => 1],
                ['category_id' => 8, 'product_id' => 22, 'position' => 2],
                ['category_id' => 8, 'product_id' => 33, 'position' => 3],
            ], ['position']);
        $this->connection->expects(self::never())->method('delete');

        $this->writer->normalise(8);
    }

    /** The same writer with `add_to_top` off, which is the other half of place(). */
    private function writerAddingToBottom(array $positions): Writer
    {
        $this->reader->method('positions')->willReturn($positions);

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($this->connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $indexer = $this->createStub(IndexerInterface::class);
        $indexer->method('isScheduled')->willReturn(false);
        $registry = $this->createStub(IndexerRegistry::class);
        $registry->method('get')->willReturn($indexer);

        $config = $this->createStub(Config::class);
        $config->method('addsToTop')->willReturn(false);

        return new Writer(
            $resource,
            $this->reader,
            $registry,
            $config,
            $this->createStub(LoggerInterface::class),
            $this->createStub(StoreOrderInterface::class)
        );
    }
}
