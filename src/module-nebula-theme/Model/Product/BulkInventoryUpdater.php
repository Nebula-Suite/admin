<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockItemRepositoryInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\CatalogInventory\Model\Indexer\Stock\Processor as StockIndexerProcessor;
use Magento\CatalogInventory\Plugin\MassUpdateProductAttribute;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\DB\Adapter\ConnectionException;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\EntityManager\EntityManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Psr\Log\LoggerInterface;

/**
 * Applies the Advanced Inventory part of a bulk update (#332), the part core's own screen leaves to
 * plugins on its Save controller, which Nebula's screen does not go through.
 *
 * Under MSI, core always publishes `inventory.mass.update`. Here the owner's rule for bulk saves holds
 * instead (board card `queue-consumers-assumption`): at or below the threshold the same handler runs
 * now, above it the same message is published. Without MSI, core's legacy path writes each stock item
 * synchronously and has no queue at all, so the same rule rides a queue of Nebula's own (#458) whose
 * consumer runs the same legacy steps. That queue carries bulk operations, as the attribute part's does, so a
 * batch that fails is recorded in the Bulk Actions log and core's admin notice instead of only in the logs (#465).
 */
class BulkInventoryUpdater
{
    public const TOPIC = 'inventory.mass.update';

    public const TOPIC_LEGACY = 'nebula.inventory.legacy_mass_update';

    private const LEGACY_CHUNK_SIZE = 500;

    public function __construct(
        private readonly BulkInventoryFields $fields,
        private readonly ObjectManagerInterface $objectManager,
        private readonly ObjectManagerConfig $objectManagerConfig,
        private readonly SerializerInterface $serializer,
        private readonly PublisherInterface $publisher,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StockRegistryInterface $stockRegistry,
        private readonly StockItemRepositoryInterface $stockItemRepository,
        private readonly DataObjectHelper $dataObjectHelper,
        private readonly StockIndexerProcessor $stockIndexerProcessor,
        private readonly ProductResource $productResource,
        private readonly BulkOperationScheduler $scheduler,
        private readonly EntityManager $entityManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Refuse a selection the inventory update cannot be applied to, before anything else in the save is written.
     *
     * @param int[] $productIds
     * @param array<string, int|float|string> $data from {@see BulkInventoryFields::collect()}
     * @return void
     * @throws LocalizedException when a selected product no longer exists
     */
    public function validate(array $productIds, array $data): void
    {
        if ($data === [] || $productIds === []) {
            return;
        }
        $gone = new LocalizedException(__(
            'Some of the selected products no longer exist. Select the products again from the product grid.'
        ));
        if (!$this->fields->usesMsi()) {
            if (count($this->existingProductIds($productIds)) !== count(array_unique($productIds))) {
                throw $gone;
            }

            return;
        }
        try {
            $this->skus($productIds);
        } catch (NoSuchEntityException) {
            throw $gone;
        }
    }

    /**
     * Write the stock data to every product now, or queue it.
     *
     * @param int[] $productIds
     * @param array<string, int|float|string> $data from {@see BulkInventoryFields::collect()}
     * @param int $websiteId
     * @param bool $synchronously whether the selection is small enough to apply now
     * @return bool true when applied now, false when queued
     * @throws LocalizedException when the queued bulk cannot be scheduled
     */
    public function apply(array $productIds, array $data, int $websiteId, bool $synchronously): bool
    {
        if ($data === [] || $productIds === []) {
            return true;
        }
        if (!$this->fields->usesMsi()) {
            if ($synchronously) {
                $this->applyLegacy($productIds, $data, $websiteId);

                return true;
            }
            $this->scheduleLegacy(array_values(array_map('intval', $productIds)), $data, $websiteId);

            return false;
        }

        $skus = $this->skus($productIds);
        $message = $this->objectManager->create(\Magento\InventoryCatalog\Model\UpdateInventory\InventoryData::class, [
            'skus' => array_values($skus),
            'data' => (string) $this->serializer->serialize($data),
        ]);
        if ($synchronously) {
            $this->objectManager->get(\Magento\InventoryCatalog\Model\UpdateInventory::class)->execute($message);

            return true;
        }
        $this->publisher->publish(self::TOPIC, $message);

        return false;
    }

    /**
     * The queue path without MSI: one bulk, one operation per chunk.
     *
     * A failure then stops only its own chunk and is recorded against it.
     *
     * @param int[] $productIds
     * @param array<string, int|float|string> $data
     * @param int $websiteId
     * @return void
     * @throws LocalizedException when the bulk cannot be scheduled
     */
    private function scheduleLegacy(array $productIds, array $data, int $websiteId): void
    {
        $messages = [];
        foreach (array_chunk($productIds, self::LEGACY_CHUNK_SIZE) as $chunk) {
            $messages[] = [
                'topic' => self::TOPIC_LEGACY,
                'payload' => ['product_ids' => $chunk, 'data' => $data, 'website_id' => $websiteId],
            ];
        }
        $this->scheduler->schedule(
            (string) __('Update Advanced Inventory for %1 selected products', count($productIds)),
            $messages
        );
    }

    /**
     * Consumer handler for {@see self::TOPIC_LEGACY}: the legacy steps for one queued chunk. Products deleted
     * between the save and the consumer run are skipped rather than failing the chunk. The outcome is written to
     * the operation, so a failure reaches the Bulk Actions log instead of a reject nobody sees.
     *
     * @param OperationInterface $operation serialized data is JSON with `product_ids`, `data` and `website_id`
     * @return void
     */
    public function processLegacy(OperationInterface $operation): void
    {
        $status = OperationInterface::STATUS_TYPE_COMPLETE;
        $errorCode = null;
        $resultMessage = null;
        try {
            $this->processLegacyPayload((string) $operation->getSerializedData());
        } catch (LocalizedException | \InvalidArgumentException $e) {
            $this->logger->critical($e);
            $status = $this->failureStatus($e);
            $errorCode = $e->getCode();
            $resultMessage = $e->getMessage();
        } catch (\Throwable $e) {
            $this->logger->critical($e);
            $status = $this->failureStatus($e);
            $errorCode = $e->getCode();
            $resultMessage = (string) __(
                'Sorry, something went wrong during the Advanced Inventory update. Please see log for details.'
            );
        }

        $operation->setStatus($status)
            ->setErrorCode($errorCode)
            ->setResultMessage($resultMessage);
        $this->entityManager->save($operation);
    }

    /**
     * Retriable when a lock wait, deadlock or lost connection caused the failure, as core's
     * ConsumerWebsiteAssign decides. The cause is looked up along the previous chain because
     * StockItemRepository::save() rethrows every error as CouldNotSaveException.
     *
     * @param \Throwable $failure
     * @return int one of the OperationInterface failure statuses
     */
    private function failureStatus(\Throwable $failure): int
    {
        for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
            if (
                $cause instanceof LockWaitException
                || $cause instanceof DeadlockException
                || $cause instanceof ConnectionException
            ) {
                return OperationInterface::STATUS_TYPE_RETRIABLY_FAILED;
            }
        }

        return OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED;
    }

    /**
     * Apply one chunk's payload.
     *
     * @param string $payload
     * @return void
     * @throws \InvalidArgumentException when the payload is not in the shape {@see self::scheduleLegacy()} writes
     */
    private function processLegacyPayload(string $payload): void
    {
        $message = $this->serializer->unserialize($payload);
        if (!is_array($message) || !is_array($message['product_ids'] ?? null) || !is_array($message['data'] ?? null)) {
            throw new \InvalidArgumentException(sprintf(
                'Malformed %s message, expected product_ids and data arrays: %s',
                self::TOPIC_LEGACY,
                substr($payload, 0, 200)
            ));
        }
        $productIds = array_map('intval', $message['product_ids']);
        if ($productIds === [] || $message['data'] === []) {
            return;
        }
        $productIds = array_values(array_intersect($productIds, $this->existingProductIds($productIds)));
        if ($productIds !== []) {
            $this->applyLegacy($productIds, $message['data'], (int) ($message['website_id'] ?? 0));
        }
    }

    /**
     * The ids among $productIds that still exist, looked up in chunks: a queued selection has no size limit.
     *
     * @param int[] $productIds
     * @return int[]
     */
    private function existingProductIds(array $productIds): array
    {
        $existing = [];
        foreach (array_chunk(array_values(array_unique($productIds)), self::LEGACY_CHUNK_SIZE) as $chunk) {
            foreach ($this->productResource->getProductsSku($chunk) as $row) {
                $existing[] = (int) $row['entity_id'];
            }
        }

        return $existing;
    }

    /**
     * @param int[] $productIds
     * @return array<int, string>
     * @throws NoSuchEntityException when a product no longer exists
     */
    private function skus(array $productIds): array
    {
        return $this->objectManager->get(\Magento\InventoryCatalogApi\Model\GetSkusByProductIdsInterface::class)
            ->execute($productIds);
    }

    /**
     * Core's legacy mass update ({@see MassUpdateProductAttribute::updateInventoryInProducts()}), step for step,
     * except that it reindexes per chunk: a queued selection has no size limit, and core's single reindex after
     * the loop leaves every item written before a failure unindexed.
     *
     * @param int[] $productIds
     * @param array<string, int|float|string> $data
     * @param int $websiteId
     * @return void
     */
    private function applyLegacy(array $productIds, array $data, int $websiteId): void
    {
        $parentProcessors = $this->parentItemProcessors();
        foreach (array_chunk($productIds, self::LEGACY_CHUNK_SIZE) as $chunk) {
            $written = [];
            try {
                foreach ($chunk as $productId) {
                    $this->applyLegacyItem($productId, $data, $websiteId, $parentProcessors);
                    $written[] = $productId;
                }
            } finally {
                if ($written !== []) {
                    $this->stockIndexerProcessor->reindexList($written);
                }
            }
        }
    }

    /**
     * @param int $productId
     * @param array<string, int|float|string> $data
     * @param int $websiteId
     * @param list<\Magento\CatalogInventory\Observer\ParentItemProcessorInterface> $parentProcessors
     * @return void
     */
    private function applyLegacyItem(int $productId, array $data, int $websiteId, array $parentProcessors): void
    {
        $stockItem = $this->stockRegistry->getStockItem($productId, $websiteId);
        $itemData = $data;
        if (!$stockItem->getProductId()) {
            $itemData['product_id'] = $productId;
        }
        $stockItemId = $stockItem->getId();
        $this->dataObjectHelper->populateWithArray($stockItem, $itemData, StockItemInterface::class);
        $stockItem->setItemId($stockItemId);
        $this->stockItemRepository->save($stockItem);
        if ($parentProcessors === []) {
            return;
        }
        $product = $this->productRepository->getById($productId);
        foreach ($parentProcessors as $processor) {
            $processor->process($product);
        }
    }

    /**
     * The parent item processors core's legacy plugin is configured with, read from its own DI arguments so a
     * product type that registers one there (Grouped does) is honoured here without being named.
     *
     * @return list<\Magento\CatalogInventory\Observer\ParentItemProcessorInterface>
     */
    private function parentItemProcessors(): array
    {
        $pool = $this->objectManagerConfig->getArguments(MassUpdateProductAttribute::class)['parentItemProcessorPool'] ?? [];
        // Developer mode keeps `instance`; the compiled config of production mode wraps arrays in `_vac_` and
        // names objects `_i_` or `_ins_`.
        $pool = is_array($pool) ? ($pool['_vac_'] ?? $pool) : [];
        $processors = [];
        foreach ($pool as $item) {
            $class = trim((string) (is_array($item) ? ($item['instance'] ?? $item['_i_'] ?? $item['_ins_'] ?? '') : $item));
            if ($class !== '') {
                $processors[] = $this->objectManager->get($class);
            }
        }

        return $processors;
    }
}
