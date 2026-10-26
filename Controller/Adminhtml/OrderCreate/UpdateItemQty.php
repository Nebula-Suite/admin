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
 * Nebula order-create: update one line's quantity on the quote, then redirect
 * back (PRG). Reuses AdminOrder\Create::updateQuoteItems; no legacy loadArea.
 * See docs-repo:nebula-admin/modernization/order-create-data-step-plan.md.
 */
class UpdateItemQty extends Action implements HttpPostActionInterface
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

        $itemId = (int) $this->getRequest()->getPost('item_id');
        $qty = (float) $this->getRequest()->getPost('qty');
        if ($itemId <= 0) {
            return $redirect;
        }
        // Qty of 0 or less removes the line, matching stock cart behaviour.
        if ($qty <= 0) {
            try {
                // Carry the form's in-progress values into the quote first, so
                // this round trip cannot discard the address (see PostedQuoteData).
                $this->postedQuoteData->apply($this->getRequest());

                $this->orderCreate->removeItem($itemId, 'quote')->recollectCart();
                $this->orderCreate->saveQuote();
            } catch (\Throwable $e) {
                $this->messageManager->addErrorMessage(__('Could not update the item.'));
            }
            return $redirect;
        }

        try {
            // Carry the form's in-progress values into the quote first, so this
            // round trip cannot discard the user's address (see PostedQuoteData).
            $this->postedQuoteData->apply($this->getRequest());

            $this->orderCreate->updateQuoteItems([$itemId => ['qty' => $qty]]);
            $this->orderCreate->saveQuote();
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not update the item quantity.'));
        }

        return $redirect;
    }
}
