<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Record;

use Magento\Customer\Model\ResourceModel\Customer\Collection as CustomerCollection;
use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory as CustomerCollectionFactory;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory as OrderCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Creditmemo\CollectionFactory as CreditmemoCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Invoice\CollectionFactory as InvoiceCollectionFactory;
use Magento\Sales\Model\ResourceModel\Order\Shipment\CollectionFactory as ShipmentCollectionFactory;

/**
 * Read-only, capped record lookup per supported entity type — the single place
 * the module finds records, shared by the "load from record" picker
 * (Controller\Adminhtml\Record\Search) and the sample-preview resolver
 * (Controller\Adminhtml\Preview\Render, which needs a real representative record
 * to render an entity-backed template's full object graph).
 *
 * Entity types are the aliases registered in VarBuilderRegistry (etc/di.xml).
 */
class RecordFinder
{
    /** Default ceiling on results returned to the picker. */
    public const LIMIT = 20;

    public function __construct(
        private readonly OrderCollectionFactory $orderCollectionFactory,
        private readonly InvoiceCollectionFactory $invoiceCollectionFactory,
        private readonly ShipmentCollectionFactory $shipmentCollectionFactory,
        private readonly CreditmemoCollectionFactory $creditmemoCollectionFactory,
        private readonly CustomerCollectionFactory $customerCollectionFactory
    ) {
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    public function search(string $entityType, string $query, int $limit = self::LIMIT): array
    {
        return match ($entityType) {
            'order' => $this->searchSales($this->orderCollectionFactory->create(), $query, $limit),
            'invoice' => $this->searchSales($this->invoiceCollectionFactory->create(), $query, $limit),
            'shipment' => $this->searchSales($this->shipmentCollectionFactory->create(), $query, $limit),
            'creditmemo' => $this->searchSales($this->creditmemoCollectionFactory->create(), $query, $limit),
            'customer_account_new', 'customer_password_reset' => $this->searchCustomers($query, $limit),
            default => [],
        };
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    private function searchSales(AbstractDb $collection, string $query, int $limit): array
    {
        if ($query !== '') {
            $collection->addFieldToFilter('increment_id', ['like' => '%' . $query . '%']);
        }
        $collection->setOrder('created_at', 'DESC');
        $collection->setPageSize($limit);
        $collection->setCurPage(1);

        $items = [];
        foreach ($collection as $record) {
            $items[] = [
                'id' => (string) $record->getEntityId(),
                'label' => (string) $record->getData('increment_id'),
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    private function searchCustomers(string $query, int $limit): array
    {
        /** @var CustomerCollection $collection */
        $collection = $this->customerCollectionFactory->create();
        $collection->addAttributeToSelect(['email', 'firstname', 'lastname']);

        if ($query !== '') {
            $collection->addAttributeToFilter([
                ['attribute' => 'email', 'like' => '%' . $query . '%'],
                ['attribute' => 'firstname', 'like' => '%' . $query . '%'],
                ['attribute' => 'lastname', 'like' => '%' . $query . '%'],
            ]);
        }
        $collection->addAttributeToSort('entity_id', 'DESC');
        $collection->setPageSize($limit);
        $collection->setCurPage(1);

        $items = [];
        foreach ($collection as $customer) {
            $name = trim((string) $customer->getFirstname() . ' ' . (string) $customer->getLastname());
            $email = (string) $customer->getEmail();
            $items[] = [
                'id' => (string) $customer->getId(),
                'label' => $name !== '' ? $name . ' <' . $email . '>' : $email,
            ];
        }

        return $items;
    }
}
