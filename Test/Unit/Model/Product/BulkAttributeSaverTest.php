<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\AsynchronousOperations\Api\Data\OperationInterfaceFactory;
use Magento\AsynchronousOperations\Model\Operation;
use Magento\AsynchronousOperations\Model\OperationStatusValidator;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Helper\Product as CatalogProductHelper;
use Magento\Catalog\Model\Indexer\Product\Flat\Processor as FlatIndexerProcessor;
use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexerProcessor;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Framework\Bulk\BulkManagementInterface;
use Magento\Framework\DataObject\IdentityGeneratorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Nebula\Theme\Model\Product\BulkAttributeSaver;
use Nebula\Theme\Model\Product\BulkOperationScheduler;

/**
 * The sync-versus-queue decision is the load-bearing half of #316: the owner
 * decision (2026-09-20, `queue-consumers-assumption`) is that small edits
 * apply immediately and only big batches ride the message queue. Every
 * comparison here names BOTH expected sides as literal strings — this estate
 * has already shipped a threshold test whose two sides silently became the
 * same value, and such a suite passes forever.
 */
final class BulkAttributeSaverTest extends TestCase
{
    /** @var list<array{0: string, 1: list<OperationInterface>, 2: string, 3: int|null}> uuid, operations, description, user */
    private array $bulks = [];

    private bool $bulkAccepted = true;

    /**
     * @param int $syncThreshold
     * @param array<string, object> $doubles collaborators to use instead of passive stubs,
     *        keyed by constructor argument name
     * @param int $queueChunkSize
     * @return BulkAttributeSaver
     */
    private function saver(int $syncThreshold, array $doubles = [], int $queueChunkSize = 100): BulkAttributeSaver
    {
        $operationFactory = $this->createStub(OperationInterfaceFactory::class);
        $operationFactory->method('create')->willReturnCallback(
            fn (array $arguments): OperationInterface
                => new Operation($this->createStub(OperationStatusValidator::class), $arguments['data'])
        );

        $identity = $this->createStub(IdentityGeneratorInterface::class);
        $identity->method('generateId')->willReturn('bulk-uuid');

        $userContext = $this->createStub(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn(7);

        $bulkManagement = $this->createStub(BulkManagementInterface::class);
        $bulkManagement->method('scheduleBulk')->willReturnCallback(
            function (string $uuid, array $operations, string $description, ?int $userId): bool {
                $this->bulks[] = [$uuid, $operations, $description, $userId];

                return $this->bulkAccepted;
            }
        );

        return new BulkAttributeSaver(
            $doubles['productAction'] ?? $this->createStub(ProductAction::class),
            $doubles['catalogProduct'] ?? $this->createStub(CatalogProductHelper::class),
            $doubles['priceIndexer'] ?? $this->createStub(PriceIndexerProcessor::class),
            $doubles['flatIndexer'] ?? $this->createStub(FlatIndexerProcessor::class),
            new BulkOperationScheduler(
                $doubles['bulkManagement'] ?? $bulkManagement,
                $operationFactory,
                $identity,
                new Json(),
                $userContext
            ),
            $syncThreshold,
            $queueChunkSize
        );
    }

    public function testTheTwoPathNamesAreDistinctNonEmptyStrings(): void
    {
        self::assertSame('sync', BulkAttributeSaver::PATH_SYNC);
        self::assertSame('queue', BulkAttributeSaver::PATH_QUEUE);
        self::assertNotSame(BulkAttributeSaver::PATH_SYNC, BulkAttributeSaver::PATH_QUEUE);
    }

    public function testSelectionAtTheThresholdSavesSynchronously(): void
    {
        self::assertSame('sync', $this->saver(3)->pathFor(3));
    }

    public function testSelectionBelowTheThresholdSavesSynchronously(): void
    {
        self::assertSame('sync', $this->saver(3)->pathFor(1));
    }

    public function testSelectionAboveTheThresholdIsQueued(): void
    {
        self::assertSame('queue', $this->saver(3)->pathFor(4));
    }

    public function testSyncSaveWritesThroughProductActionAndNeverTouchesTheQueue(): void
    {
        $productAction = $this->createMock(ProductAction::class);
        $productAction->expects(self::once())
            ->method('updateAttributes')
            ->with([11, 12], ['status' => 2], 0);

        $bulkManagement = $this->createMock(BulkManagementInterface::class);
        $bulkManagement->expects(self::never())->method('scheduleBulk');

        $flatIndexer = $this->createMock(FlatIndexerProcessor::class);
        $flatIndexer->expects(self::once())->method('reindexList')->with([11, 12]);

        $saver = $this->saver(2, [
            'productAction' => $productAction,
            'bulkManagement' => $bulkManagement,
            'flatIndexer' => $flatIndexer,
        ]);

        self::assertSame('sync', $saver->save([11, 12], ['status' => 2], [], [], 0, 1));
    }

    public function testQueuedSavePublishesAndNeverWritesDirectly(): void
    {
        $productAction = $this->createMock(ProductAction::class);
        $productAction->expects(self::never())->method('updateAttributes');
        $productAction->expects(self::never())->method('updateWebsites');

        $bulkManagement = $this->createMock(BulkManagementInterface::class);
        $bulkManagement->expects(self::once())->method('scheduleBulk')->willReturn(true);

        $saver = $this->saver(2, [
            'productAction' => $productAction,
            'bulkManagement' => $bulkManagement,
        ]);

        self::assertSame('queue', $saver->save([11, 12, 13], ['status' => 2], [], [], 0, 1));
    }

    public function testSyncSaveSkipsThePriceReindexWhenNothingPriceShapedChanged(): void
    {
        $catalogProduct = $this->createStub(CatalogProductHelper::class);
        $catalogProduct->method('isDataForPriceIndexerWasChanged')->willReturn(false);

        $priceIndexer = $this->createMock(PriceIndexerProcessor::class);
        $priceIndexer->expects(self::never())->method('reindexList');

        $saver = $this->saver(5, [
            'catalogProduct' => $catalogProduct,
            'priceIndexer' => $priceIndexer,
        ]);

        $saver->save([7], ['description' => 'x'], [], [], 0, 1);
    }

    public function testSyncWebsiteChangeUpdatesWebsitesAndReindexesPrice(): void
    {
        $catalogProduct = $this->createStub(CatalogProductHelper::class);
        $catalogProduct->method('isDataForPriceIndexerWasChanged')->willReturn(false);

        $productAction = $this->createMock(ProductAction::class);
        $productAction->expects(self::exactly(2))->method('updateWebsites');

        $priceIndexer = $this->createMock(PriceIndexerProcessor::class);
        $priceIndexer->expects(self::once())->method('reindexList')->with([7]);

        $saver = $this->saver(5, [
            'catalogProduct' => $catalogProduct,
            'productAction' => $productAction,
            'priceIndexer' => $priceIndexer,
        ]);

        $saver->save([7], [], [2], [3], 0, 1);
    }

    public function testAQueuedSaveSchedulesOperationsInTheShapeCoresConsumersRead(): void
    {
        $this->saver(1, [], 2)->save([11, 12, 13], ['status' => 2], [1], [2], 0, 3);

        self::assertCount(1, $this->bulks);
        [$uuid, $operations, $description, $userId] = $this->bulks[0];
        self::assertSame('bulk-uuid', $uuid);
        self::assertSame('Update attributes for 3 selected products', $description);
        self::assertSame(7, $userId);
        $website = ['website_assign' => [1], 'website_detach' => [2]];
        self::assertSame(
            [
                ['product_action_attribute.website.update', 'Update website assign', [11, 12], $website],
                ['product_action_attribute.update', 'Update product attributes', [11, 12], ['status' => 2]],
                ['product_action_attribute.website.update', 'Update website assign', [13], $website],
                ['product_action_attribute.update', 'Update product attributes', [13], ['status' => 2]],
            ],
            array_map(static function (OperationInterface $operation): array {
                self::assertSame('bulk-uuid', $operation->getBulkUuid());
                self::assertSame(OperationInterface::STATUS_TYPE_OPEN, $operation->getStatus());
                $data = json_decode((string) $operation->getSerializedData(), true);
                self::assertSame(0, $data['store_id']);
                self::assertSame(3, $data['website_id']);

                return [$operation->getTopicName(), $data['meta_information'], $data['product_ids'], $data['attributes']];
            }, $operations)
        );
    }

    public function testAQueuedSaveWithNothingToWriteSchedulesNoBulk(): void
    {
        self::assertSame('queue', $this->saver(1)->save([11, 12], [], [], [], 0, 1));

        self::assertSame([], $this->bulks);
    }

    public function testABulkTheQueueRefusesFailsTheSave(): void
    {
        $this->bulkAccepted = false;

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Something went wrong while processing the request.');
        $this->saver(1)->save([11, 12], ['status' => 2], [], [], 0, 1);
    }

    public function testAThresholdBelowOneIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->saver(0);
    }
}
