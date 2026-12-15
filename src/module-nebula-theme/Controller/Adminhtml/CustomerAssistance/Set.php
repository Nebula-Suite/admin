<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\CustomerAssistance;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\Customer\LoginAsCustomerState;

/**
 * Records whether a customer allows remote shopping assistance.
 *
 * WHY IT IS NOT A FIELD ON THE CUSTOMER FORM
 *
 * Core's is: `extension_attributes.assistance_allowed` on the `customer_form`
 * UI component, which Nebula removes wholesale, taking this with it. Putting it
 * back as a form field means the consent is only recorded when the whole
 * customer is saved, and the row that depends on it — Login as Customer — then
 * reads a state the screen has already stopped showing.
 *
 * It is also its own permission. `Magento_LoginAsCustomer::allow_shopping_assistance`
 * exists precisely so that changing this can be granted separately from editing
 * a customer, and a field inside the customer save cannot honour that without
 * core's two request-shape plugins agreeing with each other, which they do not.
 *
 * WHAT IT IS NOT
 *
 * It is not the customer's own opt-in. That still lives on the storefront and
 * still wins; this writes the same flag on the customer's behalf, which is what
 * core's field did and is the reason section 7 of the plan is unsure about it.
 */
class Set extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_LoginAsCustomer::allow_shopping_assistance';

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Nebula\Theme\Model\Customer\LoginAsCustomerState $loginAsCustomer
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly LoginAsCustomerState $loginAsCustomer,
        private readonly JsonFactory $jsonFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\Result\Json
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $customerId = (int) $this->getRequest()->getParam('customer_id');

        if ($customerId <= 0) {
            return $result->setData([
                'success' => false,
                'message' => (string) __('Choose a customer.'),
            ]);
        }

        $allowed = (bool) $this->getRequest()->getParam('allowed');

        try {
            $this->loginAsCustomer->setAssistanceAllowed($customerId, $allowed);
        } catch (\Exception $e) {
            $this->logger->error(
                'Nebula: recording remote shopping assistance consent failed.',
                ['error' => $e->getMessage()]
            );

            return $result->setData([
                'success' => false,
                'message' => (string) __('The preference could not be saved. Please try again.'),
            ]);
        }

        // Read the whole gate back rather than reporting what was just written.
        // The row this consent unblocks can be refused for reasons that have
        // nothing to do with it — a third party may add a resolver to core's
        // chain — and a screen that re-enabled itself on the strength of one
        // write would be offering an action the controller is about to refuse.
        $status = $this->loginAsCustomer->forCustomer($customerId);

        return $result->setData([
            'success' => true,
            'assistanceAllowed' => $status->assistanceAllowed,
            'allowed' => $status->allowed,
            'reason' => $status->getReason(),
            'message' => $allowed
                ? (string) __('This customer now allows remote shopping assistance.')
                : (string) __('This customer no longer allows remote shopping assistance.'),
        ]);
    }
}
