<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\CustomerCart;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Nebula\Theme\Model\Customer\CartSummary;

/**
 * Reconfigures a customer's cart line as core's `customer/cart_product_composite_cart/update` does: the posted
 * choices become the line's buy request through `Quote::updateItem()`, and the quote is re-totalled and saved.
 * Answers with the cart as the tab lists it.
 */
class Update extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Customer::manage';

    /** Core's add-to-cart fields, the only ones a buy request takes from this post. */
    private const BUY_REQUEST_FIELDS = ['super_attribute', 'bundle_option', 'bundle_option_qty', 'links', 'options', 'qty'];

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly CartSummary $cartSummary,
        private readonly CartRepositoryInterface $quoteRepository
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $quote = $this->cartSummary->activeQuote((int) $this->getRequest()->getParam('customer_id'));
        $itemId = (int) $this->getRequest()->getParam('item_id');
        $item = $quote?->getItemById($itemId);
        if ($quote === null || !$item) {
            return $result->setData(['ok' => false, 'message' => (string) __('This cart line no longer exists.')]);
        }

        $posted = (array) $this->getRequest()->getPostValue();
        $fields = array_intersect_key($posted, array_flip(self::BUY_REQUEST_FIELDS));
        $fields['qty'] ??= $item->getQty();
        // Nothing is uploaded here, so a file option may only keep the line's stored upload.
        foreach ($posted as $key => $value) {
            if (preg_match('/^options_\d+_file_action$/', (string) $key) === 1 && $value === 'save_old') {
                $fields[$key] = $value;
            }
        }

        try {
            $quote->updateItem($itemId, new DataObject($fields));
            $quote->collectTotals();
            $this->quoteRepository->save($quote);
        } catch (LocalizedException $e) {
            return $result->setData(['ok' => false, 'message' => $e->getMessage()]);
        }

        return $result->setData(['ok' => true, 'cart' => $this->cartSummary->forQuote($quote)]);
    }
}
