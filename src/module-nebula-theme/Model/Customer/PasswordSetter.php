<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Customer\Model\AuthenticationInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\SessionCleanerInterface;
use Magento\Customer\Model\AddressRegistry;
use Magento\Customer\Model\Customer\CredentialsValidator;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Setup\Patch\Data\AddMustChangePasswordAttribute;

/**
 * Set a customer's password on their behalf, the way core would have.
 *
 * The single place the write happens. Everything the reference extension omits
 * is here, and each omission is a public core API it did not call:
 *
 *  - the sessions are destroyed. Core's own `changePasswordForCustomer()` ends
 *    with `SessionCleanerInterface::clearFor()`. Leaving them alive means the
 *    attacker who is already signed in as that customer stays signed in after
 *    support "secures" the account, which is the commonest reason support is
 *    asked to change a password at all.
 *  - the password is checked against the store's policy, not only its length
 *    ({@see PasswordPolicy}), and against the email address.
 *  - the customer is told, through a template of our own rather than core's
 *    (see {@see PasswordChangedNotifier}).
 *  - a locked account can be unlocked in the same act. Core's reset flow never
 *    clears `lock_expires` either, so support "fixes" the password and the
 *    customer still cannot sign in, with an error saying their credentials are
 *    wrong.
 *
 * Address validation is disabled before the save for the same reason core does
 * it: this is a password-only write, and a customer carrying a legacy address
 * that no longer validates would otherwise fail with an error about an address
 * nobody touched.
 */
class PasswordSetter
{
    /**
     * Dispatched after the password is persisted. Carries no password material.
     */
    public const EVENT_PASSWORD_SET = 'nebula_customer_password_set';

    /**
     * @param \Nebula\Theme\Model\Customer\PasswordPolicy $policy
     * @param \Nebula\Theme\Model\Customer\PasswordChangedNotifier $notifier
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $customerRepository
     * @param \Magento\Customer\Model\CustomerRegistry $customerRegistry
     * @param \Magento\Customer\Model\AddressRegistry $addressRegistry
     * @param \Magento\Customer\Model\Customer\CredentialsValidator $credentialsValidator
     * @param \Magento\Customer\Api\SessionCleanerInterface $sessionCleaner
     * @param \Magento\Customer\Model\AuthenticationInterface $authentication
     * @param \Magento\Framework\Encryption\EncryptorInterface $encryptor
     * @param \Magento\Framework\Event\ManagerInterface $eventManager
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        private readonly PasswordPolicy $policy,
        private readonly PasswordChangedNotifier $notifier,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly CustomerRegistry $customerRegistry,
        private readonly AddressRegistry $addressRegistry,
        private readonly CredentialsValidator $credentialsValidator,
        private readonly SessionCleanerInterface $sessionCleaner,
        private readonly AuthenticationInterface $authentication,
        private readonly EncryptorInterface $encryptor,
        private readonly EventManager $eventManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Validate, write, sign the customer out everywhere, then tell them.
     *
     * @param \Nebula\Theme\Model\Customer\SetPasswordRequest $request
     * @return bool Whether the customer was notified. False also means "asked for and failed".
     * @throws \Magento\Framework\Exception\InputException When the password fails the store's policy.
     * @throws \Magento\Framework\Exception\NoSuchEntityException When the customer does not exist.
     * @throws \Magento\Framework\Exception\LocalizedException When the save itself fails.
     */
    public function set(SetPasswordRequest $request): bool
    {
        $customer = $this->customerRepository->getById($request->customerId);

        $this->policy->validate($request->newPassword);
        $this->credentialsValidator->checkPasswordDifferentFromEmail(
            (string) $customer->getEmail(),
            $request->newPassword
        );

        // The account is now signed in on a credential somebody else chose, and
        // read out over a telephone. The storefront makes them replace it before
        // they can do anything else; this is the flag it reads.
        $customer->setCustomAttribute(AddMustChangePasswordAttribute::ATTRIBUTE, 1);

        $secure = $this->customerRegistry->retrieveSecureData($request->customerId);
        $secure->setRpToken(null);
        $secure->setRpTokenCreatedAt(null);
        $secure->setPasswordHash($this->encryptor->getHash($request->newPassword, true));

        foreach ($customer->getAddresses() ?? [] as $address) {
            $this->addressRegistry->retrieve((int) $address->getId())->setShouldIgnoreValidation(true);
        }

        $this->customerRepository->save($customer);

        // Past this line the password has changed. Nothing below may throw its way
        // out of here: a customer who cannot be emailed still has a new password,
        // and saying otherwise would send support looking for a write that happened.
        $this->sessionCleaner->clearFor($request->customerId);

        $unlocked = false;

        if ($request->unlockAccount) {
            $this->authentication->unlock($request->customerId);
            $unlocked = true;
        }

        $notified = false;

        if ($request->notifyCustomer) {
            try {
                $this->notifier->notify($customer);
                $notified = true;
            } catch (\Exception $e) {
                $this->logger->error(
                    'Nebula: customer password set, notification not sent.',
                    ['customer_id' => $request->customerId, 'error' => $e->getMessage()]
                );
            }
        }

        $this->logger->info(
            'Nebula: an administrator set a customer password.',
            [
                'customer_id' => $request->customerId,
                'admin_username' => $request->adminUsername,
                'notified' => $notified,
                'unlocked' => $unlocked,
            ]
        );

        $this->eventManager->dispatch(
            self::EVENT_PASSWORD_SET,
            [
                'customer_id' => $request->customerId,
                'admin_user_id' => $request->adminUserId,
                'admin_username' => $request->adminUsername,
                'remote_ip' => $request->remoteIp,
                'notified' => $notified,
                'sessions_cleared' => true,
                'unlocked' => $unlocked,
            ]
        );

        return $notified;
    }
}
