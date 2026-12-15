<?php

declare(strict_types=1);

namespace Nebula\Component\Model;

use Magento\Store\Model\StoreManagerInterface;

/**
 * The symbol of the currency catalog prices are stored in, for admin screens that print a raw price.
 */
class BaseCurrencySymbol
{
    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /**
     * @param int|null $storeId the store whose scope decides the base currency (a website scope price setting differs per store), the admin scope when omitted
     * @return string the base currency symbol, or its code when the locale has no symbol
     */
    public function get(?int $storeId = null): string
    {
        $currency = $this->storeManager->getStore($storeId ?? 0)->getBaseCurrency();

        return (string) ($currency->getCurrencySymbol() ?: $currency->getCode());
    }
}
