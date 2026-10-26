<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Catalog\Helper\Product as CatalogProductHelper;
use Magento\Catalog\Model\Indexer\Product\Flat\Processor as FlatIndexerProcessor;
use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexerProcessor;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Framework\Exception\LocalizedException;

/**
 * Applies a bulk attribute / website-assignment update for a set of products,
 * choosing between the two save paths (owner decision 2026-09-20, board card
 * `queue-consumers-assumption`):
 *
 * - **sync** — at or below the threshold, the change is written immediately
 *   through {@see ProductAction}, the same class the queue consumers use, with
 *   the same reindexing the consumers perform afterwards.
 * - **queue** — above the threshold, the change is published to the stock
 *   `product_action_attribute.*` queues, exactly as core's Save controller
 *   does, and applies only when the message queue consumers run.
 *
 * The split exists because a queued update on an install whose consumers do
 * not run is a success message over a write that never happens — measured on
 * this estate (parked design, 2026-09-19). The caller is responsible for
 * telling the admin which path was taken; {@see self::save()} returns it.
 */
class BulkAttributeSaver
{
    public const PATH_SYNC = 'sync';
    public const PATH_QUEUE = 'queue';

    public const DEFAULT_SYNC_THRESHOLD = 100;

    /**
     * @param int $syncThreshold Largest selection that still saves synchronously (di.xml-tunable).
     * @param int $queueChunkSize Products per queue operation on the queue path; mirrors core's bulkSize.
     */
    public function __construct(
        private readonly ProductAction $productAction,
        private readonly CatalogProductHelper $catalogProduct,
        private readonly PriceIndexerProcessor $priceIndexerProcessor,
        private readonly FlatIndexerProcessor $flatIndexerProcessor,
        private readonly BulkOperationScheduler $scheduler,
        private readonly int $syncThreshold = self::DEFAULT_SYNC_THRESHOLD,
        private readonly int $queueChunkSize = 100
    ) {
        if ($this->syncThreshold < 1) {
            throw new \InvalidArgumentException('syncThreshold must be at least 1');
        }
        if ($this->queueChunkSize < 1) {
            throw new \InvalidArgumentException('queueChunkSize must be at least 1');
        }
    }

    public function getSyncThreshold(): int
    {
        return $this->syncThreshold;
    }

    /**
     * Which save path a selection of this size takes.
     */
    public function pathFor(int $productCount): string
    {
        return $productCount <= $this->syncThreshold ? self::PATH_SYNC : self::PATH_QUEUE;
    }

    /**
     * Apply (or queue) the update. Returns the path taken, one of
     * {@see self::PATH_SYNC} / {@see self::PATH_QUEUE}.
     *
     * @param int[] $productIds
     * @param array<string, mixed> $attributesData attribute code => new value
     * @param int[] $addWebsiteIds
     * @param int[] $removeWebsiteIds
     * @throws LocalizedException
     */
    public function save(
        array $productIds,
        array $attributesData,
        array $addWebsiteIds,
        array $removeWebsiteIds,
        int $storeId,
        int $websiteId
    ): string {
        $path = $this->pathFor(count($productIds));

        if ($path === self::PATH_SYNC) {
            $this->applyNow($productIds, $attributesData, $addWebsiteIds, $removeWebsiteIds, $storeId);
        } else {
            $this->publish($productIds, $attributesData, $addWebsiteIds, $removeWebsiteIds, $storeId, $websiteId);
        }

        return $path;
    }

    /**
     * The synchronous path: the same writes and the same reindexing the two
     * stock queue consumers perform, without the queue in between.
     *
     * @param int[] $productIds
     * @param array<string, mixed> $attributesData
     * @param int[] $addWebsiteIds
     * @param int[] $removeWebsiteIds
     */
    private function applyNow(
        array $productIds,
        array $attributesData,
        array $addWebsiteIds,
        array $removeWebsiteIds,
        int $storeId
    ): void {
        if ($attributesData !== []) {
            $this->productAction->updateAttributes($productIds, $attributesData, $storeId);
        }

        if ($removeWebsiteIds !== []) {
            $this->productAction->updateWebsites($productIds, $removeWebsiteIds, 'remove');
        }

        if ($addWebsiteIds !== []) {
            $this->productAction->updateWebsites($productIds, $addWebsiteIds, 'add');
        }

        $websitesChanged = $addWebsiteIds !== [] || $removeWebsiteIds !== [];
        if ($websitesChanged || $this->catalogProduct->isDataForPriceIndexerWasChanged($attributesData)) {
            $this->priceIndexerProcessor->reindexList($productIds);
        }

        $this->flatIndexerProcessor->reindexList($productIds);
    }

    /**
     * The queue path: byte-compatible with core's
     * {@see \Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Save::publish()},
     * so the stock consumers process our operations unchanged.
     *
     * @param int[] $productIds
     * @param array<string, mixed> $attributesData
     * @param int[] $addWebsiteIds
     * @param int[] $removeWebsiteIds
     * @throws LocalizedException
     */
    private function publish(
        array $productIds,
        array $attributesData,
        array $addWebsiteIds,
        array $removeWebsiteIds,
        int $storeId,
        int $websiteId
    ): void {
        $messages = [];
        foreach (array_chunk($productIds, $this->queueChunkSize) as $productIdsChunk) {
            if ($addWebsiteIds !== [] || $removeWebsiteIds !== []) {
                $messages[] = $this->message(
                    'Update website assign',
                    'product_action_attribute.website.update',
                    ['website_assign' => $addWebsiteIds, 'website_detach' => $removeWebsiteIds],
                    $storeId,
                    $websiteId,
                    $productIdsChunk
                );
            }

            if ($attributesData !== []) {
                $messages[] = $this->message(
                    'Update product attributes',
                    'product_action_attribute.update',
                    $attributesData,
                    $storeId,
                    $websiteId,
                    $productIdsChunk
                );
            }
        }

        $this->scheduler->schedule(
            (string) __('Update attributes for %1 selected products', count($productIds)),
            $messages
        );
    }

    /**
     * @param array<string, mixed> $dataToUpdate
     * @param int[] $productIds
     * @return array{topic: string, payload: array<string, mixed>}
     */
    private function message(
        string $meta,
        string $queue,
        array $dataToUpdate,
        int $storeId,
        int $websiteId,
        array $productIds
    ): array {
        return [
            'topic' => $queue,
            'payload' => [
                'meta_information' => $meta,
                'product_ids' => $productIds,
                'store_id' => $storeId,
                'website_id' => $websiteId,
                'attributes' => $dataToUpdate,
            ],
        ];
    }
}
