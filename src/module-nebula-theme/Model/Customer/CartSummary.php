<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\ResourceModel\Quote\CollectionFactory as QuoteCollectionFactory;
use Nebula\Theme\Model\Quote\ItemOptions;

/**
 * A customer's active shopping cart, as the customer edit page's Shopping Cart tab lists it.
 */
class CartSummary
{
    public function __construct(
        private readonly QuoteCollectionFactory $quoteCollectionFactory,
        private readonly CartRepositoryInterface $quoteRepository,
        private readonly ItemOptions $itemOptions,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * The customer's most recently updated active quote, loaded in full, or null when there is none.
     */
    public function activeQuote(int $customerId): ?Quote
    {
        $collection = $this->quoteCollectionFactory->create();
        $collection->addFieldToFilter('customer_id', $customerId);
        $collection->addFieldToFilter('is_active', 1);
        $collection->setOrder('updated_at', 'DESC');
        $collection->setPageSize(1);
        $row = $collection->getFirstItem();
        if (!$row->getId()) {
            return null;
        }

        // The repository scopes a quote to shared store ids, and the admin runs at store 0.
        $quote = $this->quoteRepository->getActive((int) $row->getId(), [(int) $row->getStoreId()]);

        return $quote instanceof Quote ? $quote : null;
    }

    /**
     * @return array{item_count: int, cart_total: float, cart_total_formatted: string, items: list<array<string, mixed>>}
     */
    public function forCustomer(int $customerId): array
    {
        $cart = ['item_count' => 0, 'cart_total' => 0.0, 'cart_total_formatted' => $this->format(0.0), 'items' => []];
        $quote = $this->activeQuote($customerId);
        if ($quote === null) {
            return $cart;
        }

        return $this->forQuote($quote);
    }

    /**
     * @return array{item_count: int, cart_total: float, cart_total_formatted: string, items: list<array<string, mixed>>}
     */
    public function forQuote(Quote $quote): array
    {
        $items = [];
        foreach ($quote->getAllVisibleItems() as $item) {
            $product = $item->getProduct();
            $items[] = [
                'id' => (int) $item->getId(),
                'name' => (string) $item->getName(),
                'sku' => (string) $item->getSku(),
                'qty' => (float) $item->getQty(),
                'price' => (float) $item->getPrice(),
                'price_formatted' => $this->format((float) $item->getPrice()),
                'subtotal' => (float) $item->getRowTotal(),
                'subtotal_formatted' => $this->format((float) $item->getRowTotal()),
                'options' => $this->itemOptions->forItem($item),
                // Core offers Configure only where the product has something to choose (`Multiaction`).
                'configurable' => $product !== null && (bool) $product->canConfigure(),
            ];
        }

        return [
            'item_count' => (int) $quote->getItemsCount(),
            'cart_total' => (float) $quote->getGrandTotal(),
            'cart_total_formatted' => $this->format((float) $quote->getGrandTotal()),
            'items' => $items,
        ];
    }

    private function format(float $amount): string
    {
        return (string) $this->priceCurrency->format($amount, false);
    }
}
