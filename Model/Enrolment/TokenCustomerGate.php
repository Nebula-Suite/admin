<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Enrolment;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Framework\Url;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Observer\RequireEnrolment;

/**
 * Why the holder of a customer token is refused, if they are.
 *
 * The REST and GraphQL counterpart of Observer\RequireTotpVerification and Observer\RequireEnrolment.
 * A token is issued for a password alone and an API call cannot be redirected or prompted, so a
 * customer with a confirmed authenticator app is always refused (the token never proved the code),
 * and a customer who must enrol is refused only once past grace.
 */
class TokenCustomerGate
{
    /**
     * @param \Nebula\Passkey\Model\Enrolment\EnrolmentRequirement $requirement
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $customers
     * @param \Nebula\Passkey\Model\Enrolment\EnrolmentConfig $config
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Nebula\Passkey\Model\Totp\TotpSecretStorage $totpSecrets
     * @param \Magento\Framework\Url $storefrontUrl
     */
    public function __construct(
        private readonly EnrolmentRequirement $requirement,
        private readonly CustomerRepositoryInterface $customers,
        private readonly EnrolmentConfig $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly TotpSecretStorage $totpSecrets,
        private readonly Url $storefrontUrl
    ) {
    }

    /**
     * The message to refuse the call with, or null when the call may go ahead.
     *
     * @param int|null $userType A UserContextInterface::USER_TYPE_* value
     * @param int|null $userId
     * @return \Magento\Framework\Phrase|null
     */
    public function refusal(?int $userType, ?int $userId): ?Phrase
    {
        if ($userType !== UserContextInterface::USER_TYPE_CUSTOMER || (int) $userId <= 0) {
            return null;
        }

        if ($this->totpSecrets->isConfirmed((int) $userId)) {
            return __(
                'This account is protected by an authenticator app, which an API token cannot verify.'
                . ' Sign in on the storefront instead: %1',
                $this->storefrontUrl->getUrl('customer/account/login')
            );
        }

        if (!$this->mustEnrol((int) $userId)) {
            return null;
        }

        return __(
            'A second factor is required for this account. Set up a passkey or an authenticator app'
            . ' on the storefront, then sign in again: %1',
            $this->storefrontUrl->getUrl(RequireEnrolment::ENROLMENT_PATH)
        );
    }

    /**
     * @param int $customerId
     * @return bool
     */
    private function mustEnrol(int $customerId): bool
    {
        // The setting is off on most installs, so ask before loading the customer.
        $websiteId = (int) $this->storeManager->getStore()->getWebsiteId();
        if (!$this->config->isEnforced($websiteId)) {
            return false;
        }

        try {
            $customer = $this->customers->getById($customerId);
        } catch (NoSuchEntityException) {
            return false;
        }

        $status = $this->requirement->evaluate($customerId, (int) $customer->getGroupId(), $websiteId, time());

        return $status->isRequired() && !$status->isInGrace();
    }
}
