<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\CustomerPassword;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\Customer\AccountUnlocker;

/**
 * Clear a customer's failed-sign-in lock, on its own.
 *
 * Its own permission, not `customer_set_password`. The ACL file's own reasoning
 * applies: a support role should be able to clear a lock without also being able
 * to take over the account by setting its password, and the reverse split (set
 * without unlock) is nonsense, so unlock is the smaller, separately grantable
 * right.
 *
 * No step-up, unlike `Set`. Setting a password writes a credential; clearing a
 * lock only resets a failure counter and grants no access, so the admin
 * password re-prompt Set carries would be friction out of proportion to the act.
 * The permission and the POST are the guard.
 */
class Unlock extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Nebula_Theme::customer_unlock';

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Nebula\Theme\Model\Customer\AccountUnlocker $accountUnlocker
     * @param \Magento\Framework\Controller\Result\JsonFactory $jsonFactory
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        Context $context,
        private readonly AccountUnlocker $accountUnlocker,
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
        // is_scalar guard, not a bare (int): customer_id[]=x arrives as an array, and casting an
        // array to int is a PHP warning that yields 1 — i.e. it would target customer 1.
        $customerIdParam = $this->getRequest()->getParam('customer_id');
        $customerId = is_scalar($customerIdParam) ? (int) $customerIdParam : 0;

        if ($customerId <= 0) {
            return $result->setData([
                'success' => false,
                'message' => (string) __('Choose a customer.'),
            ]);
        }

        try {
            $this->accountUnlocker->unlock($customerId);
        } catch (\Exception $e) {
            $this->logger->error('Nebula: unlocking a customer account failed.', ['error' => $e->getMessage()]);

            return $result->setData([
                'success' => false,
                'message' => (string) __('The account could not be unlocked. Please try again.'),
            ]);
        }

        return $result->setData([
            'success' => true,
            'message' => (string) __('The account is unlocked.'),
        ]);
    }
}
