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
 * Nebula order-create: set the quote's payment method, then redirect (PRG).
 * Offline methods (check/money order, bank transfer, cash on delivery) need only
 * the method code; methods with their own fields are a later sub-task. No legacy
 * loadArea.
 */
class SetPaymentMethod extends Action implements HttpPostActionInterface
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

            $this->orderCreate->setPaymentMethod($method);
            $this->orderCreate->saveQuote();
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not set the payment method.'));
        }

        return $redirect;
    }
}
