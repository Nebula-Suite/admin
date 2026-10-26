<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Sales\Model\AdminOrder\Create as OrderCreate;
use Nebula\Theme\Model\OrderCreate\PostedQuoteData;

/**
 * Nebula order-create: (re)collect shipping rates for the quote, then redirect
 * (PRG) so the shipping section can render the available rate cards. Replaces the
 * legacy order.loadShippingRates() AJAX.
 */
class CollectShippingRates extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::create';

    public function __construct(
        Context $context,
        private readonly OrderCreate $orderCreate,
        private readonly PostedQuoteData $postedQuoteData
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('sales/order_create/index');

        try {
            // The whole point of this fix: rates can only be collected against an
            // address the quote actually holds, and the native panels keep theirs
            // client-side until Submit. Import the posted form values first.
            $this->postedQuoteData->apply($this->getRequest());

            $this->orderCreate->collectShippingRates();
            $this->orderCreate->saveQuote();
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not fetch shipping rates.'));
        }

        return $redirect;
    }
}
