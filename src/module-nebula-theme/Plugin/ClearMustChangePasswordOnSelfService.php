<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\Customer\PasswordChangedInRequest;
use Nebula\Theme\Setup\Patch\Data\AddMustChangePasswordAttribute;

/**
 * The customer has chosen their own password, so the flag comes off.
 *
 * On `changePassword` rather than on `customer_account_edited`, because that
 * event fires for any account edit and this must clear only when the password
 * actually changed, proved by the customer supplying the current one.
 *
 * The reset-link path (`AccountManagement::resetPassword()`, reached from the
 * forgot-password email) also ends with a password the customer chose, so it
 * clears the flag the same way.
 *
 * Clearing is not enough on its own: core's account edit controller saves a
 * copy of the customer it loaded before the change, which would write the flag
 * back. Each cleared id is recorded in PasswordChangedInRequest so that
 * KeepMustChangePasswordCleared can hold the flag at 0 for the rest of the
 * request.
 */
class ClearMustChangePasswordOnSelfService
{
    /**
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $customerRepository
     * @param \Psr\Log\LoggerInterface $logger
     * @param \Nebula\Theme\Model\Customer\PasswordChangedInRequest $passwordChanged
     */
    public function __construct(
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly LoggerInterface $logger,
        private readonly PasswordChangedInRequest $passwordChanged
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
            $this->clearByEmail($email);
        }

        return $result;
    }

    /**
     * @param \Magento\Customer\Api\AccountManagementInterface $subject
     * @param bool $result
     * @param string|null $email
     * @return bool
     */
    public function afterResetPassword(
        AccountManagementInterface $subject,
        $result,
        $email = null
    ) {
        if ($result && is_string($email) && $email !== '') {
            $this->clearByEmail($email);
        }

        return $result;
    }

    /**
     * @param string $email
     * @return void
     */
    private function clearByEmail(string $email): void
    {
        try {
            $this->clear((int) $this->customerRepository->get($email)->getId());
        } catch (NoSuchEntityException $e) {
            $this->logger->warning('Nebula: could not clear the must-change flag.', ['email' => $email]);
        }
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

        // Recorded before the read, so a later stale save in this request is
        // held at 0 even if this one fails or finds the flag already off.
        $this->passwordChanged->add($customerId);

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
