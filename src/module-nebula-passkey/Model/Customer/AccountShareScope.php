<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Customer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Config\Share;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The two Magento settings that decide what a customer account means.
 *
 * Both are read straight from configuration rather than through
 * `Magento\Customer\Model\AccountManagement`, which is where the equivalent logic lives for
 * password login. That class cannot be reused here: its methods are private, and reaching them
 * would mean going through `authenticate()`, which needs the password this whole module exists to
 * replace.
 */
class AccountShareScope
{
    private const XML_PATH_CONFIRM = 'customer/create_account/confirm';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * True when one account spans every website, false when accounts are per-website.
     *
     * In per-website mode the same email address is two different customers on two websites, so a
     * credential registered on one must not sign anyone in on the other.
     */
    public function isGlobal(): bool
    {
        return (int) $this->scopeConfig->getValue(
            Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE,
            ScopeInterface::SCOPE_STORE
        ) === Share::SHARE_GLOBAL;
    }

    /**
     * Whether an outstanding confirmation key should block sign-in.
     *
     * A customer row can carry a stale `confirmation` value on an install that later turned the
     * requirement off, so the flag is consulted rather than the column alone. Per-website, because
     * that is how Magento scopes the setting: `getConfirmation()` on the customer answers for the
     * account, and this answers for the store it is signing in to.
     */
    public function isConfirmationRequired(CustomerInterface $customer): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_CONFIRM,
            ScopeInterface::SCOPE_WEBSITES,
            (int) $customer->getWebsiteId()
        );
    }
}
