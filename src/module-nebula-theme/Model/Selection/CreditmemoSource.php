<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Sales\Model\ResourceModel\Order\Creditmemo\Grid\Collection;

/**
 * Credit memos by their own number, by the order's number, or by the customer, under
 * `sales_creditmemo`.
 *
 * The refunded amount comes from `base_grand_total`, so it is shown in BASE currency, unlike the
 * invoice. That is not an inconsistency to tidy up: `sales_creditmemo_grid` carries no order
 * currency column, so base is the only figure the table can honestly report.
 */
class CreditmemoSource extends AbstractSalesDocumentSource
{
    /** `Magento\Sales\Controller\Adminhtml\Creditmemo\AbstractCreditmemo\View`, the screen this links to. */
    public function getAclResource(): string
    {
        return 'Magento_Sales::sales_creditmemo';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    /**
     * @return array<int, string>
     */
    protected function getSearchColumns(): array
    {
        return ['increment_id', 'order_increment_id', 'billing_name'];
    }

    /**
     * @param \Magento\Framework\DataObject $document
     * @return array<string, mixed>
     */
    protected function row($document): array
    {
        $id = (int) $document->getData('entity_id');
        $incrementId = (string) $document->getData('increment_id');

        return [
            'id' => $id,
            'increment_id' => $incrementId,
            'label' => '#' . $incrementId,
            'order_increment_id' => (string) $document->getData('order_increment_id'),
            'customer_name' => (string) $document->getData('billing_name'),
            'meta' => $this->meta([
                $this->orderLabel((string) $document->getData('order_increment_id')),
                (string) $document->getData('billing_name'),
                $this->formatPrice($document->getData('base_grand_total')),
            ]),
            'url' => $this->urlBuilder->getUrl('sales/creditmemo/view', ['creditmemo_id' => $id]),
        ];
    }
}
