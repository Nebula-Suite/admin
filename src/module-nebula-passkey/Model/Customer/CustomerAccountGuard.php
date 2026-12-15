<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Customer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AuthenticationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Passkey\Api\V1\Data\CustomerCredentialInterface;

/**
 * The checks Magento applies to a customer password login, applied to a passkey login too.
 *
 * A password login reaches `Magento\Customer\Model\AccountManagement\Authenticate::execute()`,
 * which refuses a locked account and an unconfirmed one before it looks at the password at all. A
 * passkey login replaces the password step and inherits none of that for free, so the same refusals
 * are made here.
 *
 * The third check has no equivalent in the password flow because the password flow cannot get it
 * wrong: it looks a customer up by email in the current website, so a customer from another website
 * is simply not found. Passkey login starts from a credential, and a credential knows which website
 * it was registered on, so the check has to be explicit. With
 * `customer/account_share/scope` set per-website the same address IS two different people on two
 * websites, and honouring a credential across that boundary would sign in the wrong one.
 *
 * The messages deliberately do not distinguish these cases from each other. A storefront login form
 * that says "this account is locked" for one address and "not confirmed" for another has told an
 * attacker which addresses have accounts.
 */
class CustomerAccountGuard
{
    public function __construct(
        private readonly AuthenticationInterface $authentication,
        private readonly StoreManagerInterface $storeManager,
        private readonly AccountShareScope $accountShareScope
    ) {
    }

    /**
     * @throws LocalizedException When this account may not be signed in to right now.
     */
    public function assertMayAuthenticate(
        CustomerInterface $customer,
        CustomerCredentialInterface $credential
    ): void {
        $customerId = (int) $customer->getId();

        if ($customerId === 0) {
            throw new LocalizedException($this->refusal());
        }

        if ($this->authentication->isLocked($customerId)) {
            throw new LocalizedException($this->refusal());
        }

        // `getConfirmation()` holds the outstanding confirmation key and is null once confirmed, so
        // a non-null value on an install that requires confirmation means the account was never
        // completed. An install that does not require it can have a stale key on old rows, which is
        // why the flag is consulted rather than the column alone.
        if ($customer->getConfirmation() && $this->accountShareScope->isConfirmationRequired($customer)) {
            throw new LocalizedException($this->refusal());
        }

        $this->assertBelongsToThisWebsite($customer, $credential);
    }

    /**
     * @throws LocalizedException
     */
    private function assertBelongsToThisWebsite(
        CustomerInterface $customer,
        CustomerCredentialInterface $credential
    ): void {
        if ($this->accountShareScope->isGlobal()) {
            // One account across every website, so a credential registered on either is this
            // customer's. Nothing to check.
            return;
        }

        $currentWebsiteId = (int) $this->storeManager->getStore()->getWebsiteId();

        if (
            (int) $credential->getWebsiteId() !== $currentWebsiteId
            || (int) $customer->getWebsiteId() !== $currentWebsiteId
        ) {
            throw new LocalizedException($this->refusal());
        }
    }

    /**
     * One answer for every refusal, so the storefront login form is not an oracle for which
     * addresses have accounts and what state they are in.
     */
    private function refusal(): \Magento\Framework\Phrase
    {
        return __('We could not sign you in with that passkey. Please try again or use your password.');
    }
}
