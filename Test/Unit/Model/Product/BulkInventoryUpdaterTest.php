<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Product;

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\AsynchronousOperations\Api\Data\OperationInterfaceFactory;
use Magento\AsynchronousOperations\Model\Operation;
use Magento\AsynchronousOperations\Model\OperationStatusValidator;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockItemRepositoryInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Model\Indexer\Stock\Processor as StockIndexerProcessor;
use Magento\CatalogInventory\Model\Stock\Item as StockItem;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\Bulk\BulkManagementInterface;
use Magento\Framework\DataObject\IdentityGeneratorInterface;
use Magento\Framework\DB\Adapter\ConnectionException;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\EntityManager\EntityManager;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface;
use Nebula\Theme\Model\Product\BulkInventoryFields;
use Nebula\Theme\Model\Product\BulkInventoryUpdater;
use Nebula\Theme\Model\Product\BulkOperationScheduler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The inventory part of a bulk save runs after the attribute part is written, so everything that can refuse it
 * must refuse in validate(), and the legacy loop must leave what it wrote indexed.
 */
final class BulkInventoryUpdaterTest extends TestCase
{
    /** @var list<list<int>> */
    private array $reindexed = [];

    /** @var list<array{0: string, 1: mixed}> */
    private array $published = [];

    /** @var list<array{0: string, 1: list<OperationInterface>, 2: string, 3: int|null}> uuid, operations, description, user */
    private array $bulks = [];

    private bool $bulkAccepted = true;

    /** @var list<OperationInterface> operations the consumer wrote back */
    private array $recorded = [];

    private int $saved = 0;

    /** @var list<int> size of each existence query */
    private array $skuQueries = [];

    /**
     * @param bool $msi
     * @param list<array{entity_id: int, sku: string}> $existing rows the product resource reports
     * @param \Closure|null $onSave called for each stock item saved
     * @param ProductRepositoryInterface|null $productRepository
     * @return BulkInventoryUpdater
     */
    private function updater(
        bool $msi,
        array $existing = [],
        ?\Closure $onSave = null,
        ?ProductRepositoryInterface $productRepository = null
    ): BulkInventoryUpdater {
        $fields = $this->createStub(BulkInventoryFields::class);
        $fields->method('usesMsi')->willReturn($msi);

        $getSkus = $this->createStub(GetSkusByProductIdsInterface::class);
        $getSkus->method('execute')->willThrowException(new NoSuchEntityException(__('gone')));
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturn($getSkus);

        $productResource = $this->createStub(ProductResource::class);
        $productResource->method('getProductsSku')->willReturnCallback(
            function (array $ids) use ($existing): array {
                $this->skuQueries[] = count($ids);

                return array_values(array_filter(
                    $existing,
                    static fn (array $row): bool => in_array($row['entity_id'], $ids, true)
                ));
            }
        );

        $stockRegistry = $this->createStub(StockRegistryInterface::class);
        $stockRegistry->method('getStockItem')->willReturnCallback(
            fn (): StockItemInterface => (new \ReflectionClass(StockItem::class))->newInstanceWithoutConstructor()
        );
        $stockItemRepository = $this->createStub(StockItemRepositoryInterface::class);
        $stockItemRepository->method('save')->willReturnCallback(
            function (StockItemInterface $item) use ($onSave): StockItemInterface {
                $this->saved++;
                if ($onSave !== null) {
                    $onSave($item);
                }

                return $item;
            }
        );

        $indexer = $this->createStub(StockIndexerProcessor::class);
        $indexer->method('reindexList')->willReturnCallback(function (array $ids): void {
            $this->reindexed[] = array_values($ids);
        });

        $publisher = $this->createStub(PublisherInterface::class);
        $publisher->method('publish')->willReturnCallback(function (string $topic, mixed $message): void {
            $this->published[] = [$topic, $message];
        });

        $bulkManagement = $this->createStub(BulkManagementInterface::class);
        $bulkManagement->method('scheduleBulk')->willReturnCallback(
            function (string $uuid, array $operations, string $description, ?int $userId): bool {
                $this->bulks[] = [$uuid, $operations, $description, $userId];

                return $this->bulkAccepted;
            }
        );
        $operationFactory = $this->createStub(OperationInterfaceFactory::class);
        $operationFactory->method('create')->willReturnCallback(
            fn (array $arguments): OperationInterface
                => new Operation($this->createStub(OperationStatusValidator::class), $arguments['data'])
        );
        $identity = $this->createStub(IdentityGeneratorInterface::class);
        $identity->method('generateId')->willReturn('bulk-1');
        $userContext = $this->createStub(UserContextInterface::class);
        $userContext->method('getUserId')->willReturn(7);
        $entityManager = $this->createStub(EntityManager::class);
        $entityManager->method('save')->willReturnCallback(function (object $entity): object {
            $this->recorded[] = $entity;

            return $entity;
        });

        return new BulkInventoryUpdater(
            $fields,
            $objectManager,
            $this->createStub(ObjectManagerConfig::class),
            new Json(),
            $publisher,
            $productRepository ?? $this->createStub(ProductRepositoryInterface::class),
            $stockRegistry,
            $stockItemRepository,
            $this->createStub(DataObjectHelper::class),
            $indexer,
            $productResource,
            new BulkOperationScheduler($bulkManagement, $operationFactory, $identity, new Json(), $userContext),
            $entityManager,
            $this->createStub(LoggerInterface::class)
        );
    }

    /**
     * @param array<string, mixed>|string $payload
     * @return OperationInterface
     */
    private function operation(array|string $payload): OperationInterface
    {
        return new Operation($this->createStub(OperationStatusValidator::class), [
            'bulk_uuid' => 'bulk-1',
            'topic_name' => BulkInventoryUpdater::TOPIC_LEGACY,
            'serialized_data' => is_string($payload) ? $payload : (string) json_encode($payload),
            'status' => OperationInterface::STATUS_TYPE_OPEN,
        ]);
    }

    public function testAProductDeletedSinceSelectionIsRefusedUpFrontWithoutMsi(): void
    {
        $this->expectException(LocalizedException::class);
        $this->updater(false, [['entity_id' => 1, 'sku' => 'a']])->validate([1, 2], ['qty' => 1.0]);
    }

    public function testAProductDeletedSinceSelectionIsRefusedUpFrontUnderMsi(): void
    {
        $this->expectException(LocalizedException::class);
        $this->updater(true)->validate([1, 2], ['qty' => 1.0]);
    }

    public function testAnExistingSelectionPassesValidation(): void
    {
        $this->updater(false, [['entity_id' => 1, 'sku' => 'a'], ['entity_id' => 2, 'sku' => 'b']])
            ->validate([1, 2], ['qty' => 1.0]);
        $this->updater(true)->validate([1, 2], []);

        $this->addToAssertionCount(1);
    }

    public function testWithoutMsiASelectionAtTheThresholdIsWrittenNowAndNothingIsQueued(): void
    {
        self::assertTrue($this->updater(false)->apply(range(1, 100), ['qty' => 1.0], 0, true));

        self::assertSame(100, $this->saved);
        self::assertSame([], $this->published);
    }

    public function testWithoutMsiASelectionAboveTheThresholdIsQueuedAndNothingIsWritten(): void
    {
        self::assertFalse($this->updater(false)->apply(range(1, 101), ['qty' => 2.5], 2, false));

        self::assertSame(0, $this->saved);
        self::assertSame([], $this->reindexed);
        self::assertSame([], $this->published, 'The queue is reached through the bulk, not a bare publish.');
        self::assertCount(1, $this->bulks);
        [$uuid, $operations, $description, $userId] = $this->bulks[0];
        self::assertSame('Update Advanced Inventory for 101 selected products', $description);
        self::assertSame(7, $userId);
        self::assertCount(1, $operations);
        self::assertSame('bulk-1', $uuid);
        self::assertSame($uuid, $operations[0]->getBulkUuid());
        self::assertSame('nebula.inventory.legacy_mass_update', $operations[0]->getTopicName());
        self::assertSame(OperationInterface::STATUS_TYPE_OPEN, $operations[0]->getStatus());
        self::assertSame(
            ['product_ids' => range(1, 101), 'data' => ['qty' => 2.5], 'website_id' => 2],
            json_decode((string) $operations[0]->getSerializedData(), true)
        );
    }

    public function testWithoutMsiAQueuedSelectionIsOneOperationPerChunk(): void
    {
        $this->updater(false)->apply(range(1, 1203), ['qty' => 1.0], 0, false);

        $chunks = array_map(
            static fn (OperationInterface $operation): array
                => json_decode((string) $operation->getSerializedData(), true)['product_ids'],
            $this->bulks[0][1]
        );
        self::assertSame([range(1, 500), range(501, 1000), range(1001, 1203)], $chunks);
    }

    public function testWithoutMsiABulkTheQueueRefusesFailsTheSave(): void
    {
        $this->bulkAccepted = false;

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Something went wrong while processing the request.');
        $this->updater(false)->apply(range(1, 101), ['qty' => 1.0], 0, false);
    }

    public function testAQueuedChunkThatFailsIsRecordedOnItsOperation(): void
    {
        $existing = array_map(static fn (int $id): array => ['entity_id' => $id, 'sku' => 's' . $id], range(1, 3));
        $updater = $this->updater(false, $existing, function (): void {
            if ($this->saved === 2) {
                throw new \RuntimeException('database went away');
            }
        });
        $operation = $this->operation(['product_ids' => [1, 2, 3], 'data' => ['qty' => 1.0], 'website_id' => 0]);

        $updater->processLegacy($operation);

        self::assertSame([$operation], $this->recorded);
        self::assertSame(OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED, $operation->getStatus());
        self::assertStringContainsString('Advanced Inventory update', (string) $operation->getResultMessage());
        self::assertSame([[1]], $this->reindexed);
    }

    /**
     * @return array<string, array{\Exception}>
     */
    public static function transientDatabaseErrors(): array
    {
        return [
            'deadlock' => [new DeadlockException('deadlock')],
            'lock wait' => [new LockWaitException('lock wait timeout')],
            'lost connection' => [new ConnectionException('server has gone away')],
        ];
    }

    /**
     * StockItemRepository::save() wraps every error in CouldNotSaveException, so the transient cause only
     * survives as the previous exception.
     */
    #[DataProvider('transientDatabaseErrors')]
    public function testAQueuedChunkThatHitsATransientDatabaseErrorIsRecordedAsRetriable(\Exception $cause): void
    {
        $existing = [['entity_id' => 1, 'sku' => 'a']];
        $updater = $this->updater(false, $existing, static function () use ($cause): void {
            throw new CouldNotSaveException(__('The stock item was unable to be saved. Please try again.'), $cause);
        });
        $operation = $this->operation(['product_ids' => [1], 'data' => ['qty' => 1.0], 'website_id' => 0]);

        $updater->processLegacy($operation);

        self::assertSame(OperationInterface::STATUS_TYPE_RETRIABLY_FAILED, $operation->getStatus());
    }

    public function testAQueuedChunkWhoseSaveFailsForAnotherReasonIsNotRetriable(): void
    {
        $existing = [['entity_id' => 1, 'sku' => 'a']];
        $updater = $this->updater(false, $existing, static function (): void {
            throw new CouldNotSaveException(
                __('The stock item was unable to be saved. Please try again.'),
                new \RuntimeException('duplicate entry')
            );
        });
        $operation = $this->operation(['product_ids' => [1], 'data' => ['qty' => 1.0], 'website_id' => 0]);

        $updater->processLegacy($operation);

        self::assertSame(OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED, $operation->getStatus());
    }

    public function testTheLegacyConsumerWritesTheQueuedSelectionAndSkipsProductsDeletedSince(): void
    {
        $updater = $this->updater(false, [['entity_id' => 1, 'sku' => 'a'], ['entity_id' => 3, 'sku' => 'c']]);

        $operation = $this->operation(['product_ids' => [1, 2, 3], 'data' => ['qty' => 1.0], 'website_id' => 0]);

        $updater->processLegacy($operation);

        self::assertSame(2, $this->saved);
        self::assertSame([[1, 3]], $this->reindexed);
        self::assertSame([$operation], $this->recorded);
        self::assertSame(OperationInterface::STATUS_TYPE_COMPLETE, $operation->getStatus());
    }

    public function testTheLegacyPathReindexesPerChunkAndWhatItWroteBeforeAFailure(): void
    {
        $ids = range(1, 1203);
        $saved = 0;
        $updater = $this->updater(false, [], static function () use (&$saved): void {
            if (++$saved === 1102) {
                throw new \RuntimeException('database went away');
            }
        });

        try {
            $updater->apply($ids, ['qty' => 1.0], 0, true);
            self::fail('The failure must reach the caller.');
        } catch (\RuntimeException) {
        }

        self::assertSame([range(1, 500), range(501, 1000), range(1001, 1101)], $this->reindexed);
    }

    public function testTheLegacyPathLoadsNoProductWhenNoParentProcessorIsConfigured(): void
    {
        $repository = $this->createMock(ProductRepositoryInterface::class);
        $repository->expects(self::never())->method('getById');

        self::assertTrue($this->updater(false, [], null, $repository)->apply([1, 2], ['qty' => 1.0], 0, true));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function malformedLegacyMessages(): array
    {
        return [
            'not JSON' => ['{'],
            'not an object' => ['"42"'],
            'product ids missing' => ['{"data":{"qty":1},"website_id":0}'],
            'product ids not a list' => ['{"product_ids":"1,2","data":{"qty":1},"website_id":0}'],
            'data missing' => ['{"product_ids":[1,2],"website_id":0}'],
        ];
    }

    /**
     * @param string $payload
     * @return void
     */
    #[DataProvider('malformedLegacyMessages')]
    public function testTheLegacyConsumerRecordsAMalformedMessageAsFailedInsteadOfComplete(string $payload): void
    {
        $updater = $this->updater(false, [['entity_id' => 1, 'sku' => 'a'], ['entity_id' => 2, 'sku' => 'b']]);
        $operation = $this->operation($payload);

        $updater->processLegacy($operation);

        self::assertSame(0, $this->saved);
        self::assertSame(OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED, $operation->getStatus());
    }

    public function testTheLegacyConsumerLooksUpExistingProductsInChunks(): void
    {
        $ids = range(1, 1203);
        $existing = array_map(static fn (int $id): array => ['entity_id' => $id, 'sku' => 's' . $id], $ids);

        $this->updater(false, $existing)->processLegacy(
            $this->operation(['product_ids' => $ids, 'data' => ['qty' => 1.0], 'website_id' => 0])
        );

        self::assertSame([500, 500, 203], $this->skuQueries);
        self::assertSame(1203, $this->saved);
    }

    public function testValidationLooksUpExistingProductsInChunks(): void
    {
        $ids = range(1, 1203);
        $existing = array_map(static fn (int $id): array => ['entity_id' => $id, 'sku' => 's' . $id], $ids);

        $this->updater(false, $existing)->validate($ids, ['qty' => 1.0]);

        self::assertSame([500, 500, 203], $this->skuQueries);
    }
}
