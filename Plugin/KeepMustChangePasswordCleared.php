<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Nebula\Theme\Model\Customer\PasswordChangedInRequest;
use Nebula\Theme\Setup\Patch\Data\AddMustChangePasswordAttribute;

/**
 * A save later in the same request must not put the must-change flag back.
 *
 * `Magento\Customer\Controller\Account\EditPost` loads the customer, builds the
 * object it will save from that load, changes the password (which clears the
 * flag through ClearMustChangePasswordOnSelfService), and only then saves the
 * object it built first. That object still holds flag = 1, and the save
 * restored it: the customer chose a new password and stayed locked behind the
 * gate. This forces the flag to 0 on any save of a customer whose password
 * changed in this request, and touches no other customer.
 */
class KeepMustChangePasswordCleared
{
    /**
     * @param \Nebula\Theme\Model\Customer\PasswordChangedInRequest $passwordChanged
     */
    public function __construct(
        private readonly PasswordChangedInRequest $passwordChanged
    ) {
    }

    /**
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $subject
     * @param \Magento\Customer\Api\Data\CustomerInterface $customer
     * @param string|null $passwordHash
     * @return null
     */
    public function beforeSave(
        CustomerRepositoryInterface $subject,
        CustomerInterface $customer,
        $passwordHash = null
    ) {
        $customerId = (int) $customer->getId();

        if ($customerId > 0 && $this->passwordChanged->has($customerId)) {
            $customer->setCustomAttribute(AddMustChangePasswordAttribute::ATTRIBUTE, 0);
        }

        return null;
    }
}
