<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Enrolment;

use Magento\Customer\Controller\AccountInterface;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus;
use Nebula\Passkey\Model\Enrolment\EnrolmentSession;

/**
 * Postpone enrolment for this session, which only a customer still in their grace period may do.
 */
class Skip extends Action implements AccountInterface, HttpPostActionInterface
{
    /**
     * @param \Magento\Framework\App\Action\Context $context
     * @param \Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus $status
     * @param \Nebula\Passkey\Model\Enrolment\EnrolmentSession $enrolmentSession
     */
    public function __construct(
        Context $context,
        private readonly CurrentCustomerStatus $status,
        private readonly EnrolmentSession $enrolmentSession
    ) {
        parent::__construct($context);
    }

    /**
     * Nullable: the customer auth plugin returns null for guests (see Totp/Index.php).
     *
     * @return \Magento\Framework\Controller\ResultInterface|null
     */
    public function execute(): ?ResultInterface
    {
        if (!$this->status->get()->isInGrace()) {
            return $this->resultRedirectFactory->create()->setPath('nebulapasskey/account_enrolment');
        }

        $this->enrolmentSession->defer();

        return $this->resultRedirectFactory->create()->setPath('customer/account');
    }
}
