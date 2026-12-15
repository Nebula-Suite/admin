<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\OrderCreate;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Model\Quote\ItemOptions;

/**
 * View model for the Nebula order-create cart panel. Reads the current admin
 * quote and returns display-ready rows so the template holds no data access.
 * The quote is the source of truth: products are added via the picker's PRG
 * controller and quantities/removals via the cart's PRG controllers, so the
 * cart always reflects the persisted quote (no legacy loadArea).
 */
class Cart implements ArgumentInterface
{
    public function __construct(
        private readonly QuoteSession $quoteSession,
        private readonly ImageHelper $imageHelper,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly ItemOptions $itemOptions
    ) {
    }

    /**
     * Display-ready cart rows.
     *
     * @return array<int, array{id:int,name:string,sku:string,qty:float,price:string,rowTotal:string,thumbnail:string,options:list<array{label:string,value:string}>}>
     */
    public function getItems(): array
    {
        $quote = $this->quoteSession->getQuote();
        $store = $quote->getStore();
        $rows = [];

        foreach ($quote->getAllVisibleItems() as $item) {
            $rows[] = [
                'id' => (int) $item->getId(),
                'name' => (string) $item->getName(),
                'sku' => (string) $item->getSku(),
                'qty' => (float) $item->getQty(),
                'price' => $this->priceCurrency->format(
                    (float) $item->getCalculationPrice(),
                    false,
                    PriceCurrencyInterface::DEFAULT_PRECISION,
                    $store
                ),
                'rowTotal' => $this->priceCurrency->format(
                    (float) $item->getRowTotal(),
                    false,
                    PriceCurrencyInterface::DEFAULT_PRECISION,
                    $store
                ),
                'thumbnail' => $this->thumbnail($item->getProduct()),
                'options' => $this->itemOptions->forItem($item),
            ];
        }

        return $rows;
    }

    public function hasItems(): bool
    {
        return $this->getItems() !== [];
    }

    /** Number of distinct line items. */
    public function getLineCount(): int
    {
        return count($this->getItems());
    }

    /** Total units across all lines. */
    public function getUnitCount(): float
    {
        $total = 0.0;
        foreach ($this->quoteSession->getQuote()->getAllVisibleItems() as $item) {
            $total += (float) $item->getQty();
        }

        return $total;
    }

    /** Thumbnail URL for a quote item's product; '' if unavailable. */
    private function thumbnail(?\Magento\Catalog\Model\Product $product): string
    {
        if ($product === null) {
            return '';
        }
        try {
            $helper = clone $this->imageHelper;
            return (string) $helper->init($product, 'product_listing_thumbnail')
                ->setImageFile((string) $product->getThumbnail())
                ->resize(80)
                ->getUrl();
        } catch (\Throwable $e) {
            // A single missing image must never blank the cart.
            return '';
        }
    }
}
