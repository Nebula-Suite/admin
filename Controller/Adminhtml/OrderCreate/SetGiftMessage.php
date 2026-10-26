<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\GiftMessage\Model\Save as GiftMessageSave;
use Magento\Sales\Model\AdminOrder\Create as OrderCreate;
use Nebula\Theme\Model\OrderCreate\PostedQuoteData;

/**
 * Nebula order-create: persist gift messages on the quote, then redirect back (PRG).
 *
 * Core did this through `order.loadArea(['items'], true, data)`, the legacy partial-render AJAX
 * that every other panel on this page has already stopped using and whose hidden DOM targets were
 * deleted in phase 4.5. This is the same save, reached the way the rest of the page reaches its
 * mutations: a PRG controller that ts/util/order-create-ajax.ts posts to and whose redirect it
 * follows, swapping only the regions that changed.
 *
 * The payload is unchanged from core's: `giftmessage[<entityId>][type|sender|recipient|message]`,
 * read by `GiftMessage\Model\Save::saveAllInQuote()`. Nothing new to keep in sync.
 */
class SetGiftMessage extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::create';

    public function __construct(
        Context $context,
        private readonly OrderCreate $orderCreate,
        private readonly GiftMessageSave $giftMessageSave,
        private readonly PostedQuoteData $postedQuoteData
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);
        $redirect->setPath('sales/order_create/index');

        $giftmessages = $this->getRequest()->getPost('giftmessage');
        if (!is_array($giftmessages) || $giftmessages === []) {
            return $redirect;
        }

        try {
            // Carry the form's in-progress values into the quote first, so this round trip cannot
            // discard the address the user is part way through typing (see PostedQuoteData).
            $this->postedQuoteData->apply($this->getRequest());

            $this->giftMessageSave->setGiftmessages($giftmessages)->saveAllInQuote();
            $this->orderCreate->saveQuote();
        } catch (LocalizedException $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage(__('Could not save the gift message.'));
        }

        return $redirect;
    }
}
