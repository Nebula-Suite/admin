<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Record;

use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory as CreditmemoCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Shipment\CollectionFactory as ShipmentCollectionFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the id a preview record field is given into the sales entity's
 * PRIMARY KEY (entity_id) that the repositories load by.
 *
 * Two id families reach this resolver. The record PICKER ({@see RecordFinder},
 * which also backs the code editor's record search) fills the field with the
 * ENTITY_ID it returns. A merchant typing free-hand instead enters the human
 * `increment_id` they see on the order (e.g. `1000008605`) — but
 * `OrderRepositoryInterface::get()` (and the invoice/shipment/creditmemo
 * repositories) load by `entity_id` only.
 *
 * Policy: INCREMENT-FIRST. The input is looked up as an `increment_id` — the
 * previewed store's row preferred, then any store, newest first (the unique
 * key is (increment_id, store_id), so cross-store collisions must resolve
 * deterministically). Only a canonical numeric miss falls back to being
 * treated as an entity_id. Accepted tradeoff: a third-party module issuing
 * SHORT numeric increment ids can shadow a same-valued entity_id — the
 * increment interpretation deliberately wins because that is the number the
 * admin grid shows and merchants type.
 */
class IncrementIdResolver
{
    public function __construct(
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly InvoiceCollectionFactory $invoiceCollectionFactory,
        private readonly ShipmentCollectionFactory $shipmentCollectionFactory,
        private readonly CreditmemoCollectionFactory $creditmemoCollectionFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param string $entityType one of order|invoice|shipment|creditmemo
     * @param string $recordId   the raw value from the preview record field
     * @param int    $storeId    the store view the preview renders under
     * @return int the entity_id to load, or 0 when nothing matches
     */
    public function resolve(string $entityType, string $recordId, int $storeId): int
    {
        $recordId = trim($recordId);
        if ($recordId === '') {
            return 0;
        }

        $entityId = $this->byIncrementId($entityType, $recordId, $storeId);
        if ($entityId > 0) {
            return $entityId;
        }

        // Fall back to an entity_id only for a CANONICAL numeric input. The
        // strict string round-trip rejects zero-padded increments: a
        // "000000124" that missed above must never silently load entity 124.
        return ctype_digit($recordId) && $recordId === (string) (int) $recordId
            ? (int) $recordId
            : 0;
    }

    private function byIncrementId(string $entityType, string $recordId, int $storeId): int
    {
        $factory = match ($entityType) {
            'order' => $this->orderCollectionFactory,
            'invoice' => $this->invoiceCollectionFactory,
            'shipment' => $this->shipmentCollectionFactory,
            'creditmemo' => $this->creditmemoCollectionFactory,
            default => null,
        };
        if ($factory === null) {
            return 0;
        }

        try {
            // Store-preferred pass: the previewed store's record wins outright.
            $preferred = $factory->create();
            $preferred->addFieldToFilter('increment_id', $recordId);
            $preferred->addFieldToFilter('store_id', $storeId);
            $preferred->setPageSize(1);
            $entityId = (int) $preferred->getFirstItem()->getId();
            if ($entityId > 0) {
                return $entityId;
            }

            // Any-store pass, newest entity first — deterministic when the same
            // increment exists under several stores none of which is previewed.
            $anyStore = $factory->create();
            $anyStore->addFieldToFilter('increment_id', $recordId);
            $anyStore->setOrder('entity_id', 'DESC');
            $anyStore->setPageSize(1);

            return (int) $anyStore->getFirstItem()->getId();
        } catch (Throwable $e) {
            // A DB/collection failure must not masquerade as "record not found".
            $this->logger->warning('Nebula email editor: increment_id lookup failed.', [
                'entityType' => $entityType,
                'recordId' => $recordId,
                'exception' => $e->getMessage(),
            ]);

            return 0;
        }
    }
}
