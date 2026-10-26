<?php

declare(strict_types=1);

namespace Nebula\System\Block\Adminhtml\Bulk;

use Magento\AsynchronousOperations\Api\Data\BulkSummaryInterface;
use Magento\AsynchronousOperations\Model\Operation\Details as OperationDetails;
use Magento\AsynchronousOperations\Model\ResourceModel\Bulk\CollectionFactory as BulkCollectionFactory;
use Magento\AsynchronousOperations\Ui\Component\DataProvider\Operation\Failed\SearchResultFactory as FailedFactory;
use Magento\AsynchronousOperations\Ui\Component\DataProvider\Operation\Retriable\SearchResultFactory as RetriableFactory;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * Action (bulk) details.
 *
 * A block plus a template plus a layout override, the way the six sales detail
 * views are built, rather than a NebulaForm: nothing on the page is editable.
 * The one thing it does is Retry, which is not a save — it re-queues the
 * operations behind the error codes the admin ticked.
 *
 * RUNTIME COUPLING: Magento_AsynchronousOperations. `magento/module-asynchronous-operations`
 * was dropped from this package's manifest on 2026-09-18 as one of ten inert requires
 * (Nebula-Admin#214); it arrives with `magento/product-community-edition` regardless, and a
 * require never stopped a merchant DISABLING the module.
 *
 * This one is the easiest of the three to miss, because the coupling is invisible in a type hint:
 * `Magento\Framework\Bulk\BulkStatusInterface` lives in the framework, and its only `preference`
 * is declared by Magento_AsynchronousOperations. Switch that module off and the interface resolves
 * to nothing. The classes above are core's own too, so this block and
 * `Model\ResourceModel\Bulk\Grid\Collection` both go with it.
 *
 * Every collection here is core's own, so what the page shows and what core's
 * page showed come from the same queries: the retriable list is grouped by
 * error code with a COUNT, the failed list is per operation and carries the
 * serialized entity link.
 */
class Details extends Template
{
    /** @var array<string, mixed>|null */
    private ?array $bulk = null;

    /** @var array<string, int>|null */
    private ?array $counts = null;

    public function __construct(
        Context $context,
        private readonly BulkCollectionFactory $bulkCollectionFactory,
        private readonly OperationDetails $operationDetails,
        private readonly RetriableFactory $retriableFactory,
        private readonly FailedFactory $failedFactory,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->setTemplate('Nebula_System::bulk/details.phtml');
    }

    public function getBulkUuid(): string
    {
        return (string) $this->getRequest()->getParam('uuid', '');
    }

    /**
     * @return array<string, mixed>
     */
    public function getBulk(): array
    {
        if ($this->bulk !== null) {
            return $this->bulk;
        }

        $uuid = $this->getBulkUuid();

        if ($uuid === '') {
            return $this->bulk = [];
        }

        $collection = $this->bulkCollectionFactory->create();
        $collection->addFieldToFilter(BulkSummaryInterface::BULK_ID, $uuid);
        $row = $collection->getFirstItem();

        return $this->bulk = $row->getId() === null && $row->getData(BulkSummaryInterface::BULK_ID) === null
            ? []
            : $row->getData();
    }

    /**
     * Operation counts by readable key: operations_total, operations_successful,
     * operations_failed, failed_retriable, failed_not_retriable, rejected, open.
     *
     * @return array<string, int>
     */
    public function getCounts(): array
    {
        return $this->counts ??= $this->operationDetails->getDetails($this->getBulkUuid());
    }

    /**
     * Core's own sentence, kept word for word so the page reads the same as the
     * one it replaces.
     */
    public function getSummary(): \Magento\Framework\Phrase|string
    {
        $counts = $this->getCounts();

        if ((int) $counts['operations_successful'] === 0 && (int) $counts['operations_failed'] === 0) {
            return __('Pending, in queue...');
        }

        $summary = __('%1 items selected for mass update', $counts['operations_total'])->__toString();

        if ((int) $counts['operations_successful'] > 0) {
            $summary .= __(', %1 successfully updated', $counts['operations_successful']);
        }

        if ((int) $counts['operations_failed'] > 0) {
            $summary .= __(', %1 failed to update', $counts['operations_failed']);
        }

        return $summary;
    }

    /**
     * Retriably failed operations, grouped by error code. One row per distinct
     * error, with how many operations share it — the unit Retry works in.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRetriableRows(): array
    {
        return $this->toRows($this->retriableFactory->create()->getItems());
    }

    /**
     * Operations that failed in a way that cannot be retried, one row each.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFailedRows(): array
    {
        return $this->toRows($this->failedFactory->create()->getItems());
    }

    public function getRetryUrl(): string
    {
        return $this->getUrl('bulk/bulk/retry', ['uuid' => $this->getBulkUuid()]);
    }

    public function getBackUrl(): string
    {
        return $this->getUrl('bulk/index/index');
    }

    /**
     * @param array<int, \Magento\Framework\DataObject> $items
     * @return array<int, array<string, mixed>>
     */
    private function toRows(array $items): array
    {
        $rows = [];

        foreach ($items as $item) {
            $rows[] = $item->getData();
        }

        return $rows;
    }
}
