<?php

declare(strict_types=1);

namespace Nebula\Currency\Block\Adminhtml\System;

use Magento\Framework\View\Element\AbstractBlock;

class Currencysymbol extends \Magento\CurrencySymbol\Block\Adminhtml\System\Currencysymbol
{
    /**
     * Keep the stock data loading behavior but remove the stock top toolbar button.
     */
    protected function _prepareLayout()
    {
        parent::_prepareLayout();

        $toolbar = $this->getToolbar();
        if ($toolbar instanceof AbstractBlock) {
            $toolbar->unsetChild('save_button');
        }

        return $this;
    }
}
