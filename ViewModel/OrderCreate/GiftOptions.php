<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel\OrderCreate;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\GiftMessage\Helper\Message as GiftMessageHelper;
use Magento\GiftMessage\Model\MessageFactory;

/**
 * View model for the Nebula order-create gift options panel.
 *
 * Replaces core's arrangement, which was a per-item "Gift Options" link opening a Prototype
 * tooltip popup over a shared scratch form (`current_item_giftmessage_*`), copying values in on
 * open and back out on OK, then persisting through `order.loadArea(['items'], ...)`.
 *
 * Nebula renders the fields inline instead, one set per item, so there is no popup, no scratch
 * form and no copying. The template holds no data access; everything it needs is here.
 *
 * The field names are core's and deliberately so: `giftmessage[<entityId>][type|sender|recipient|
 * message]` is what `GiftMessage\Model\Save::saveAllInQuote()` reads, so the payload this panel
 * posts is the same one core's own controller has always accepted.
 */
class GiftOptions implements ArgumentInterface
{
    public function __construct(
        private readonly QuoteSession $quoteSession,
        private readonly GiftMessageHelper $messageHelper,
        private readonly MessageFactory $messageFactory
    ) {
    }

    /**
     * Is the order-level gift message allowed for this quote?
     */
    public function isOrderMessageAllowed(): bool
    {
        $quote = $this->quoteSession->getQuote();

        return (bool) $this->messageHelper->isMessagesAllowed('quote', $quote, $quote->getStore());
    }

    /**
     * The order-level message, keyed the way the POST wants it.
     *
     * @return array{id:int,sender:string,recipient:string,message:string}
     */
    public function getOrderMessage(): array
    {
        $quote = $this->quoteSession->getQuote();

        return ['id' => (int) $quote->getId()] + $this->readMessage((int) $quote->getGiftMessageId());
    }

    /**
     * Items that accept a gift message, with whatever is already on them.
     *
     * An item the store config excludes is left out entirely rather than rendered disabled: a
     * field the merchant cannot use is noise, and core's own helper is the authority on which
     * items qualify.
     *
     * @return array<int, array{id:int,name:string,sku:string,sender:string,recipient:string,message:string}>
     */
    public function getItems(): array
    {
        $quote = $this->quoteSession->getQuote();
        $rows = [];

        foreach ($quote->getAllVisibleItems() as $item) {
            if (!$this->messageHelper->isMessagesAllowed('item', $item, $item->getStoreId())) {
                continue;
            }

            $rows[] = [
                'id' => (int) $item->getId(),
                'name' => (string) $item->getName(),
                'sku' => (string) $item->getSku(),
            ] + $this->readMessage((int) $item->getGiftMessageId());
        }

        return $rows;
    }

    /**
     * Is there anything for this panel to show at all?
     */
    public function hasAnything(): bool
    {
        return $this->isOrderMessageAllowed() || $this->getItems() !== [];
    }

    /**
     * @return array{sender:string,recipient:string,message:string}
     */
    private function readMessage(int $messageId): array
    {
        $blank = ['sender' => '', 'recipient' => '', 'message' => ''];

        if ($messageId <= 0) {
            return $blank;
        }

        $message = $this->messageFactory->create()->load($messageId);

        if (!$message->getId()) {
            return $blank;
        }

        return [
            'sender' => (string) $message->getSender(),
            'recipient' => (string) $message->getRecipient(),
            'message' => (string) $message->getMessage(),
        ];
    }
}
