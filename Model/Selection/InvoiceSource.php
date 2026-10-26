<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

/**
 * Invoices by their own number, by the order's number, or by the customer, under `sales_invoice`.
 *
 * `sales_invoice_grid` is the only one of the three document grids carrying the customer's email,
 * so this is also the document you can reach by pasting an address out of a support ticket.
 *
 * The total is formatted in the ORDER's currency, which `grand_total` is denominated in. An invoice
 * raised in USD against a EUR store is a USD invoice for good, and a launcher that restates it in
 * store currency shows a number nobody was charged.
 */
class InvoiceSource extends AbstractSalesDocumentSource
{
    /**
     * A NAME, not a class reference, and it has to be.
     *
     * Magento ships the shipment and credit memo grid collections as real classes and the invoice
     * one as a virtualType of `UiComponent\DataProvider\SearchResult`, so there is nothing to
     * write `::class` against. The estate already names it this way: it is the value bound to
     * `sales_order_invoice.collection` in NebulaTheme's own CollectionRegistry.
     */
    private const COLLECTION = 'Magento\\Sales\\Model\\ResourceModel\\Order\\Invoice\\Grid\\Collection';

    /** `Magento\Sales\Controller\Adminhtml\Invoice\AbstractInvoice\View`, the screen this links to. */
    public function getAclResource(): string
    {
        return 'Magento_Sales::sales_invoice';
    }

    protected function getCollectionName(): string
    {
        return self::COLLECTION;
    }

    /**
     * @return array<int, string>
     */
    protected function getSearchColumns(): array
    {
        return ['increment_id', 'order_increment_id', 'customer_name', 'customer_email'];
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
            'customer_name' => (string) $document->getData('customer_name'),
            'meta' => $this->meta([
                $this->orderLabel((string) $document->getData('order_increment_id')),
                (string) $document->getData('customer_name'),
                $this->formatPrice(
                    $document->getData('grand_total'),
                    (string) $document->getData('order_currency_code')
                ),
            ]),
            'url' => $this->urlBuilder->getUrl('sales/invoice/view', ['invoice_id' => $id]),
        ];
    }
}
