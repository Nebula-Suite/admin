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
 * Nebula order-create: remove one line from the quote, then redirect back (PRG).
 * Reuses the core quote logic; no legacy loadArea. See
 * docs-repo:nebula-admin/modernization/order-create-data-step-plan.md.
 */
class RemoveItem extends Action implements HttpPostActionInterface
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
        if ($itemId <= 0) {
            return $redirect;
        }

        try {
            // Carry the form's in-progress values into the quote first, so this
            // round trip cannot discard the user's address (see PostedQuoteData).
            $this->postedQuoteData->apply($this->getRequest());

            $this->orderCreate->removeItem($itemId, 'quote')->recollectCart();
            $this->orderCreate->saveQuote();
            $this->messageManager->addSuccessMessage(__('The item was removed from the order.'));
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not remove the item.'));
        }

        return $redirect;
    }
}
