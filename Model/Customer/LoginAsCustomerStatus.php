<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

/**
 * Everything the Password & Security panel needs to draw the Login as Customer
 * rows, answered once, before anything is clicked.
 *
 * Core answers most of this only after the admin has clicked: the refusal comes
 * back as JSON and is read in a modal. The commonest refusal is that the
 * customer has not allowed remote shopping assistance, and the toggle that
 * fixes it is on the same screen, so the click, the modal and the hunt are
 * three steps that a rendered state replaces with none.
 */
class LoginAsCustomerStatus
{
    /**
     * @param bool $moduleAvailable Magento's Login as Customer modules are installed and enabled
     * @param bool $featureEnabled login_as_customer/general/enabled
     * @param bool $mayLogin the admin role holds Magento_LoginAsCustomer::login
     * @param bool $allowed the whole gate says yes for this customer
     * @param string[] $messages why the gate says no, in core's own words
     * @param bool $assistanceSupported Magento_LoginAsCustomerAssistance is installed and enabled
     * @param bool $assistanceAllowed this customer allows remote shopping assistance
     * @param bool $mayChangeAssistance the role holds Magento_LoginAsCustomer::allow_shopping_assistance
     * @param bool $sessionActive this admin already has a session open as this customer
     * @param array<int, array{value: int, label: string}> $storeViews the store views to choose between
     * @param bool $needsStoreChoice the admin must pick one before the login can proceed
     */
    public function __construct(
        public readonly bool $moduleAvailable = false,
        public readonly bool $featureEnabled = false,
        public readonly bool $mayLogin = false,
        public readonly bool $allowed = false,
        public readonly array $messages = [],
        public readonly bool $assistanceSupported = false,
        public readonly bool $assistanceAllowed = false,
        public readonly bool $mayChangeAssistance = false,
        public readonly bool $sessionActive = false,
        public readonly array $storeViews = [],
        public readonly bool $needsStoreChoice = false
    ) {
    }

    /**
     * Whether the panel draws these rows at all.
     *
     * A role without the permission sees no row rather than a disabled one:
     * a disabled control still advertises a capability, and advertising one an
     * admin can never have is how a support ticket starts.
     *
     * @return bool
     */
    public function isVisible(): bool
    {
        return $this->moduleAvailable && $this->featureEnabled && $this->mayLogin;
    }

    /**
     * The single sentence the disabled row states, or an empty string when the
     * row is not disabled.
     *
     * @return string
     */
    public function getReason(): string
    {
        return implode(' ', $this->messages);
    }
}
