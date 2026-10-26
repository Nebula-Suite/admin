<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Enrolment;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The enrolment rule evaluated for whoever is signed in on the current website, once per request.
 */
class CurrentCustomerStatus
{
    /** @var \Nebula\Passkey\Model\Enrolment\EnrolmentStatus|null */
    private ?EnrolmentStatus $status = null;

    /**
     * @param \Nebula\Passkey\Model\Enrolment\EnrolmentRequirement $requirement
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly EnrolmentRequirement $requirement,
        private readonly CustomerSession $customerSession,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return \Nebula\Passkey\Model\Enrolment\EnrolmentStatus
     */
    public function get(): EnrolmentStatus
    {
        if ($this->status === null) {
            $this->status = $this->customerSession->isLoggedIn()
                ? $this->requirement->evaluate(
                    (int) $this->customerSession->getCustomerId(),
                    (int) $this->customerSession->getCustomerGroupId(),
                    (int) $this->storeManager->getStore()->getWebsiteId(),
                    $this->now()
                )
                : new EnrolmentStatus(false);
        }

        return $this->status;
    }

    /**
     * @return int Unix timestamp
     */
    public function now(): int
    {
        return time();
    }
}
