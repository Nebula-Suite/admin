<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Setup\Patch\Data\AddMustChangePasswordAttribute;

/**
 * The customer has chosen their own password, so the flag comes off.
 *
 * On `changePassword` rather than on `customer_account_edited`, because that
 * event fires for any account edit and this must clear only when the password
 * actually changed, proved by the customer supplying the current one.
 *
 * The reset-token path is deliberately not covered here: a customer who follows
 * a reset link also ends up with a password of their own, and
 * `AccountManagement::resetPassword()` is where that lands. It is a separate
 * method with a separate signature; adding it is one more `after` and belongs
 * with the test that proves it.
 */
class ClearMustChangePasswordOnSelfService
{
    /**
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $customerRepository
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param \Magento\Customer\Api\AccountManagementInterface $subject
     * @param bool $result
     * @param string $email
     * @return bool
     */
    public function afterChangePassword(
        AccountManagementInterface $subject,
        bool $result,
        string $email
    ): bool {
        if ($result) {
            try {
                $this->clear((int) $this->customerRepository->get($email)->getId());
            } catch (NoSuchEntityException $e) {
                $this->logger->warning('Nebula: could not clear the must-change flag.', ['email' => $email]);
            }
        }

        return $result;
    }

    /**
     * @param \Magento\Customer\Api\AccountManagementInterface $subject
     * @param bool $result
     * @param int $customerId
     * @return bool
     */
    public function afterChangePasswordById(
        AccountManagementInterface $subject,
        bool $result,
        int $customerId
    ): bool {
        if ($result) {
            $this->clear($customerId);
        }

        return $result;
    }

    /**
     * @param int $customerId
     * @return void
     */
    private function clear(int $customerId): void
    {
        if ($customerId <= 0) {
            return;
        }

        try {
            $customer = $this->customerRepository->getById($customerId);
            $attribute = $customer->getCustomAttribute(AddMustChangePasswordAttribute::ATTRIBUTE);

            if ($attribute === null || !$attribute->getValue()) {
                return;
            }

            $customer->setCustomAttribute(AddMustChangePasswordAttribute::ATTRIBUTE, 0);
            $this->customerRepository->save($customer);
        } catch (\Exception $e) {
            // The password has already changed. Failing to clear a flag must not
            // turn a successful change into an error the customer sees.
            $this->logger->error(
                'Nebula: the must-change flag survived a self-service password change.',
                ['customer_id' => $customerId, 'error' => $e->getMessage()]
            );
        }
    }
}
