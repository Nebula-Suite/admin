<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\CustomerCart;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\Model\Customer\CartSummary;
use Nebula\Theme\Model\OrderCreate\Configure\ProductConfiguration as Configuration;

/**
 * A customer's cart line for the Configure dialog: what its product asks for, and what the line holds now, as core's
 * `customer/cart_product_composite_cart/configure` loads it.
 */
class Item extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Customer::manage';

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly CartSummary $cartSummary,
        private readonly Configuration $configuration
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $quote = $this->cartSummary->activeQuote((int) $this->getRequest()->getParam('customer_id'));
        $item = $quote?->getItemById((int) $this->getRequest()->getParam('item_id'));
        if ($quote === null || !$item) {
            return $result->setData(['ok' => false, 'message' => (string) __('This cart line no longer exists.')]);
        }

        $product = $this->configuration->describe([(int) $item->getProductId()], $quote->getStore())[0] ?? null;

        return $result->setData([
            'ok' => $product !== null,
            'product' => $product,
            'buyRequest' => $item->getBuyRequest()->getData(),
            'qty' => (float) $item->getQty(),
        ]);
    }
}
