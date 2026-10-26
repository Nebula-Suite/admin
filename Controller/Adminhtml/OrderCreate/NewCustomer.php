<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\OrderCreate;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultFactory;

/**
 * Nebula order-create: start an order for a NEW customer (feature parity with
 * stock's "Create New Customer" button = order.setCustomerId(false)).
 *
 * The Index controller's _initSession() reads customer_id with a truthy guard,
 * so `customer_id/0` cannot express "new customer" via plain GET nav. This sets
 * the quote session's customer id to 0 explicitly (0 !== null, so
 * Create\Form::getCustomerSelectorDisplay() returns 'none' and the flow advances
 * past the picker) and redirects into the order form, which renders a blank
 * account form. The customer record is created when the order is submitted.
 *
 * See docs-repo:nebula-admin/modernization/order-create-rebuild.md (Phase 1 parity).
 */
class NewCustomer extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::create';

    public function __construct(
        Context $context,
        private readonly QuoteSession $quoteSession
    ) {
        parent::__construct($context);
    }

    public function execute(): Redirect
    {
        $this->quoteSession->setCustomerId(0);

        /** @var Redirect $redirect */
        $redirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        return $redirect->setPath('sales/order_create/index');
    }
}
