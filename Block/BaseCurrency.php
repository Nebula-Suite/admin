<?php

declare(strict_types=1);

namespace Nebula\Component\Block;

use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Component\Model\BaseCurrencySymbol;

/**
 * Lets a template that only holds a plain block (a snippet included from many callers) reach the base currency symbol.
 */
class BaseCurrency extends Template
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly BaseCurrencySymbol $symbol,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @param int|null $storeId the store scope to read the base currency from, the admin scope when omitted
     * @return string the base currency symbol
     */
    public function getSymbol(?int $storeId = null): string
    {
        return $this->symbol->get($storeId);
    }
}
