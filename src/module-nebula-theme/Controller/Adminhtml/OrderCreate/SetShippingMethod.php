<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Model\AdminOrder\Create as OrderCreate;
use Nebula\Theme\Model\OrderCreate\PostedQuoteData;

/**
 * Nebula order-create: set the quote's shipping method, then redirect (PRG).
 * Collects rates first so the chosen method is valid. No legacy loadArea.
 */
class SetShippingMethod extends Action implements HttpPostActionInterface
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

        $method = (string) $this->getRequest()->getPost('method');
        if ($method === '') {
            return $redirect;
        }

        try {
            // Carry the form's in-progress values into the quote first, so this
            // round trip cannot discard the user's address (see PostedQuoteData).
            $this->postedQuoteData->apply($this->getRequest());

            // Order matters. setShippingMethod() only writes the code onto the
            // shipping address and flags a recollect; it does not price anything,
            // and saveQuote() does not collect totals either (AdminOrder\Create's
            // recollectCart() acts on the customer's cart, not this quote).
            // collectShippingRates() is what calls collectTotals(), so it has to
            // run AFTER the method is set. With the old order the quote saved with
            // the method stored but shipping_amount 0 and shipping_description
            // null, and the placed order was never charged for shipping.
            $this->orderCreate->setShippingMethod($method);
            $this->orderCreate->collectShippingRates();
            $this->orderCreate->saveQuote();
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not set the shipping method.'));
        }

        return $redirect;
    }
}
