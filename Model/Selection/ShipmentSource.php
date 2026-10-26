<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Sales\Model\ResourceModel\Order\Shipment\Grid\Collection;

/**
 * Shipments by their own number, by the order's number, or by the customer, under `sales_shipment`.
 *
 * A shipment has no money on it, so the sub-line carries the item count instead of a total. That is
 * the fact someone asking about a shipment is usually holding: whether the whole order went out or
 * part of it.
 */
class ShipmentSource extends AbstractSalesDocumentSource
{
    /** `Magento\Sales\Controller\Adminhtml\Shipment\AbstractShipment\View`, the screen this links to. */
    public function getAclResource(): string
    {
        return 'Magento_Sales::shipment';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    /**
     * `sales_shipment_grid` carries no customer email, so unlike the invoice this cannot be reached
     * by pasting an address. `customer_name` and `billing_name` are both searched because a gift or
     * drop-ship order is the case where they differ, and either is a reasonable thing to type.
     *
     * @return array<int, string>
     */
    protected function getSearchColumns(): array
    {
        return ['increment_id', 'order_increment_id', 'customer_name', 'billing_name'];
    }

    /**
     * @param \Magento\Framework\DataObject $document
     * @return array<string, mixed>
     */
    protected function row($document): array
    {
        $id = (int) $document->getData('entity_id');
        $incrementId = (string) $document->getData('increment_id');
        $quantity = $document->getData('total_qty');

        return [
            'id' => $id,
            'increment_id' => $incrementId,
            'label' => '#' . $incrementId,
            'order_increment_id' => (string) $document->getData('order_increment_id'),
            'customer_name' => (string) $document->getData('customer_name'),
            'meta' => $this->meta([
                $this->orderLabel((string) $document->getData('order_increment_id')),
                (string) $document->getData('customer_name'),
                $quantity !== null && $quantity !== ''
                    ? (string) __('%1 items', (int) $quantity)
                    : '',
            ]),
            'url' => $this->urlBuilder->getUrl('sales/shipment/view', ['shipment_id' => $id]),
        ];
    }
}
