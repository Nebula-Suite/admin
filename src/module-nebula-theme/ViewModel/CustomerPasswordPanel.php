<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Customer\Model\AuthenticationInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Theme\Controller\Adminhtml\CustomerPassword\Set;
use Nebula\Theme\Controller\Adminhtml\CustomerPassword\Unlock;
use Nebula\Theme\Model\Customer\LoginAsCustomerState;
use Nebula\Theme\Model\Customer\LoginAsCustomerStatus;
use Nebula\Theme\Model\Customer\PasswordPolicy;

/**
 * What the Password & Security panel needs to know, so the template asks
 * questions instead of answering them.
 */
class CustomerPasswordPanel implements ArgumentInterface
{
    /**
     * Core's own admin route. Reused rather than wrapped: it mints the secret,
     * resolves the store view, re-checks the gate and carries the ACL that
     * guards all three. A second controller would duplicate the gate, which is
     * the part most likely to drift.
     */
    private const LOGIN_AS_CUSTOMER_ROUTE = 'loginascustomer/login/login';

    /**
     * @param \Magento\Framework\AuthorizationInterface $authorization
     * @param \Nebula\Theme\Model\Customer\PasswordPolicy $policy
     * @param \Magento\Customer\Model\AuthenticationInterface $authentication
     * @param \Nebula\Theme\Model\Customer\LoginAsCustomerState $loginAsCustomer
     * @param \Magento\Backend\Model\UrlInterface $url
     * @param \Magento\Framework\Data\Form\FormKey $formKey
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly PasswordPolicy $policy,
        private readonly AuthenticationInterface $authentication,
        private readonly LoginAsCustomerState $loginAsCustomer,
        private readonly BackendUrl $url,
        private readonly FormKey $formKey
    ) {
    }

    /**
     * Decision D3: the permission is the feature's on switch, so the row is not
     * drawn for a role that could not use it.
     *
     * @return bool
     */
    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed(Set::ADMIN_RESOURCE);
    }

    /**
     * @return string
     */
    public function getSetUrl(): string
    {
        // camelCase, not customer_password: ActionList turns an underscore into a
        // namespace separator, so `customer_password` looks for Controller\Adminhtml\
        // Customer\Password\Set and 404s. Same convention as nebula/orderCreate/*.
        return $this->url->getUrl('nebula/customerPassword/set');
    }

    /**
     * @return string
     */
    public function getFormKey(): string
    {
        return (string) $this->formKey->getFormKey();
    }

    /**
     * The rule the dialog states, read from the same place the check reads it.
     *
     * @return string
     */
    public function getPolicyHint(): string
    {
        return $this->policy->describe();
    }

    /**
     * @return int
     */
    public function getMinimumLength(): int
    {
        return $this->policy->getMinimumLength();
    }

    /**
     * Whether the unlock row is worth drawing at all.
     *
     * Core's reset flow never clears `lock_expires`, so support can set a
     * working password and leave the customer locked out with an error saying
     * their credentials are wrong.
     *
     * @param int $customerId
     * @return bool
     */
    public function isLocked(int $customerId): bool
    {
        return $customerId > 0 && $this->authentication->isLocked($customerId);
    }

    /**
     * Decision D3 again, for the standalone unlock: clearing a lock is its own
     * permission, so the row is not drawn for a role that lacks it. A role may
     * hold this without `customer_set_password` — that split is the point.
     *
     * @return bool
     */
    public function isUnlockAllowed(): bool
    {
        return $this->authorization->isAllowed(Unlock::ADMIN_RESOURCE);
    }

    /**
     * @return string
     */
    public function getUnlockUrl(): string
    {
        // camelCase for the same ActionList reason as getSetUrl().
        return $this->url->getUrl('nebula/customerPassword/unlock');
    }

    /**
     * The whole Login as Customer answer for this customer, read before
     * anything is clicked.
     *
     * @param int $customerId
     * @return \Nebula\Theme\Model\Customer\LoginAsCustomerStatus
     */
    public function getLoginAsCustomer(int $customerId): LoginAsCustomerStatus
    {
        return $this->loginAsCustomer->forCustomer($customerId);
    }

    /**
     * @return string
     */
    public function getLoginAsCustomerUrl(): string
    {
        return $this->url->getUrl(self::LOGIN_AS_CUSTOMER_ROUTE);
    }

    /**
     * @return string
     */
    public function getAssistanceUrl(): string
    {
        return $this->url->getUrl('nebula/customerAssistance/set');
    }

    /**
     * @return string
     */
    public function getEndSessionUrl(): string
    {
        return $this->url->getUrl('nebula/customerLoginAs/end');
    }
}
