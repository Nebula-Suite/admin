<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\CustomerLoginAs;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Nebula\Theme\Model\Customer\LoginAsCustomerState;

/**
 * Ends the customer session this administrator has open.
 *
 * Core offers this on the storefront only, as Close Session in the banner, so
 * an administrator who has finished with the tab and closed it has no way to
 * end the session and nothing in the admin that says one is open. Both halves
 * of that are on the customer screen now.
 *
 * Starting a session and ending one are the same permission on purpose: nobody
 * who could open a session should be prevented from closing it.
 */
class End extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_LoginAsCustomer::login';

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Nebula\Theme\Model\Customer\LoginAsCustomerState $loginAsCustomer
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     */
    public function __construct(
        Context $context,
        private readonly LoginAsCustomerState $loginAsCustomer,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute(): Json
    {
        $ended = $this->loginAsCustomer->endSession();

        return $this->jsonFactory->create()->setData([
            'success' => $ended,
            'message' => $ended
                ? (string) __('The customer session has ended.')
                : (string) __('The session could not be ended. Please try again.'),
        ]);
    }
}
