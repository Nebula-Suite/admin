<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\OrderCreate;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * View model for the order-create Order Summary rail. Reads the current admin
 * quote's collected totals (the quote is saved after every add/remove/qty PRG,
 * so totals are fresh on each page render). Data access stays out of the
 * template.
 *
 * Transition note: legacy method/address/coupon changes still refresh via the
 * old loadArea('totals') partial, which does not re-render this rail — so after
 * one of those the summary is correct only on the next full page load. That gap
 * closes as those sections move to PRG (Phases C/D).
 */
class Summary implements ArgumentInterface
{
    public function __construct(
        private readonly QuoteSession $quoteSession,
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * Summary lines above the grand total.
     *
     * @return array<int, array{label:string, value:string, negative:bool}>
     */
    public function getRows(): array
    {
        $quote = $this->quoteSession->getQuote();
        $store = $quote->getStore();
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();

        $rows = [];
        $rows[] = ['label' => (string) __('Subtotal'), 'value' => $this->fmt((float) $quote->getSubtotal(), $store), 'negative' => false];

        $discount = (float) $address->getDiscountAmount();
        if (abs($discount) > 0.0001) {
            $rows[] = ['label' => (string) __('Discount'), 'value' => $this->fmt($discount, $store), 'negative' => true];
        }

        if (!$quote->isVirtual()) {
            $rows[] = ['label' => (string) __('Shipping'), 'value' => $this->fmt((float) $address->getShippingAmount(), $store), 'negative' => false];
        }

        $tax = (float) $address->getTaxAmount();
        if (abs($tax) > 0.0001) {
            $rows[] = ['label' => (string) __('Tax'), 'value' => $this->fmt($tax, $store), 'negative' => false];
        }

        return $rows;
    }

    public function getGrandTotal(): string
    {
        $quote = $this->quoteSession->getQuote();
        return $this->fmt((float) $quote->getGrandTotal(), $quote->getStore());
    }

    /** Whether a new-order confirmation email can be offered (store-scoped). */
    public function getCurrencyLabel(): string
    {
        return (string) $this->quoteSession->getQuote()->getStore()->getCurrentCurrencyCode();
    }

    private function fmt(float $amount, $store): string
    {
        return $this->priceCurrency->format(
            $amount,
            false,
            PriceCurrencyInterface::DEFAULT_PRECISION,
            $store
        );
    }
}
