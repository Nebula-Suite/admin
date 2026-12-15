<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\Config\Share;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads the whole Login as Customer gate for one customer, before the admin
 * clicks anything.
 *
 * WHY IT REACHES THROUGH THE OBJECT MANAGER
 *
 * Magento's Login as Customer modules are optional, and Nebula's theme pack has
 * to install on a store that runs none of them. Their classes are autoloadable
 * either way, but their DI preferences only exist while they are enabled, so
 * type-hinting `IsLoginAsCustomerEnabledForCustomerInterface` in a constructor
 * makes this class — and with it the entire Password & Security panel, and with
 * that every customer edit page — fail to build on an install that has them
 * switched off. There is no declarative way to say "inject this only if that
 * module is enabled".
 *
 * So the module manager decides and the lookup happens once the answer is yes,
 * which is the same shape {@see \Nebula\Passkey\Model\TwoFactor\AdminTwoFactorBridge}
 * uses for `Magento_TwoFactorAuth`, and it is confined to this one class.
 *
 * WHAT IT DOES NOT DO
 *
 * It does not decide anything. The login itself stays on core's
 * `loginascustomer/login/login`, which mints the secret and re-checks this same
 * gate; a second implementation of the gate is the part most likely to drift
 * away from the one that actually guards the action.
 */
class LoginAsCustomerState
{
    private const CORE_MODULE = 'Magento_LoginAsCustomer';
    private const ADMIN_UI_MODULE = 'Magento_LoginAsCustomerAdminUi';
    private const ASSISTANCE_MODULE = 'Magento_LoginAsCustomerAssistance';

    private const ACL_LOGIN = 'Magento_LoginAsCustomer::login';
    private const ACL_ASSISTANCE = 'Magento_LoginAsCustomer::allow_shopping_assistance';

    private const CONFIG_ENABLED = 'login_as_customer/general/enabled';
    private const CONFIG_MANUAL_STORE_CHOICE = 'login_as_customer/general/store_view_manual_choice_enabled';

    private const IS_ENABLED_FOR_CUSTOMER =
        \Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerEnabledForCustomerInterface::class;
    private const IS_SESSION_ACTIVE = \Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerSessionActiveInterface::class;
    private const IS_ASSISTANCE_ENABLED =
        \Magento\LoginAsCustomerAssistance\Api\IsAssistanceEnabledInterface::class;
    private const SET_ASSISTANCE = \Magento\LoginAsCustomerAssistance\Api\SetAssistanceInterface::class;
    private const DELETE_AUTHENTICATION_DATA =
        \Magento\LoginAsCustomerApi\Api\DeleteAuthenticationDataForUserInterface::class;

    /**
     * @param \Magento\Framework\AuthorizationInterface $authorization
     * @param \Magento\Framework\Module\Manager $moduleManager
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \Magento\Framework\ObjectManagerInterface $objectManager
     * @param \Magento\Backend\Model\Auth\Session $adminSession
     * @param \Magento\Customer\Api\CustomerRepositoryInterface $customerRepository
     * @param \Magento\Customer\Model\Config\Share $share
     * @param \Magento\Store\Model\StoreManagerInterface $storeManager
     * @param \Psr\Log\LoggerInterface $logger
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ModuleManager $moduleManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ObjectManagerInterface $objectManager,
        private readonly AdminSession $adminSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly Share $share,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param int $customerId
     * @return \Nebula\Theme\Model\Customer\LoginAsCustomerStatus
     */
    public function forCustomer(int $customerId): LoginAsCustomerStatus
    {
        if ($customerId <= 0 || !$this->isModuleAvailable()) {
            return new LoginAsCustomerStatus();
        }

        $featureEnabled = $this->scopeConfig->isSetFlag(self::CONFIG_ENABLED);
        $mayLogin = $this->authorization->isAllowed(self::ACL_LOGIN);

        if (!$featureEnabled || !$mayLogin) {
            // Nothing below is drawn, so nothing below is worth a query.
            return new LoginAsCustomerStatus(
                moduleAvailable: true,
                featureEnabled: $featureEnabled,
                mayLogin: $mayLogin
            );
        }

        $gate = $this->readGate($customerId);
        $assistanceSupported = $this->moduleManager->isEnabled(self::ASSISTANCE_MODULE);
        $storeViews = $this->getStoreViews($customerId);
        $manualChoice = $this->scopeConfig->isSetFlag(self::CONFIG_MANUAL_STORE_CHOICE);

        return new LoginAsCustomerStatus(
            moduleAvailable: true,
            featureEnabled: true,
            mayLogin: true,
            allowed: $gate['allowed'],
            messages: $gate['messages'],
            assistanceSupported: $assistanceSupported,
            assistanceAllowed: $assistanceSupported && $this->isAssistanceAllowed($customerId),
            mayChangeAssistance: $this->authorization->isAllowed(self::ACL_ASSISTANCE),
            sessionActive: $this->isSessionActive($customerId),
            storeViews: $storeViews,
            needsStoreChoice: $manualChoice && count($storeViews) > 1
        );
    }

    /**
     * Persist the customer's remote shopping assistance consent.
     *
     * Written through core's own `SetAssistanceInterface` rather than through
     * the customer repository, even though the removed core field went the
     * repository route. The repository path only works because
     * `CustomerExtractorPlugin` reads a bare `assistance_allowed` request
     * parameter while `CustomerDataValidatePlugin` reads a nested
     * `customer[extension_attributes][assistance_allowed]` one — two shapes of
     * the same value, either of which a form can satisfy without satisfying the
     * other. Consent is also not a field of the customer form here: it is its
     * own act, with its own permission, taking effect when it is given.
     *
     * @param int $customerId
     * @param bool $allowed
     * @return void
     */
    public function setAssistanceAllowed(int $customerId, bool $allowed): void
    {
        if ($customerId <= 0 || !$this->moduleManager->isEnabled(self::ASSISTANCE_MODULE)) {
            return;
        }

        /** @var \Magento\LoginAsCustomerAssistance\Api\SetAssistanceInterface $setAssistance */
        $setAssistance = $this->objectManager->get(self::SET_ASSISTANCE);
        $setAssistance->execute($customerId, $allowed);
    }

    /**
     * End the session this administrator has open as a customer.
     *
     * Deleting the authentication row is what core's own admin logout does, and
     * it genuinely ends the storefront session rather than only hiding the
     * banner: `InvalidateExpiredSessionPlugin` runs before every storefront
     * action and clears the customer session the moment the row is gone.
     *
     * Core's table holds one row per administrator, so this ends whichever
     * session this administrator has open — which is the same one the row
     * reports, and never another admin's.
     *
     * @return bool
     */
    public function endSession(): bool
    {
        $adminId = (int) $this->adminSession->getUser()?->getId();

        if ($adminId <= 0 || !$this->isModuleAvailable()) {
            return false;
        }

        try {
            /** @var \Magento\LoginAsCustomerApi\Api\DeleteAuthenticationDataForUserInterface $delete */
            $delete = $this->objectManager->get(self::DELETE_AUTHENTICATION_DATA);
            $delete->execute($adminId);

            return true;
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Nebula: could not end the Login as Customer session: ' . $e->getMessage()
            );

            return false;
        }
    }

    /**
     * @return bool
     */
    private function isModuleAvailable(): bool
    {
        return $this->moduleManager->isEnabled(self::CORE_MODULE)
            && $this->moduleManager->isEnabled(self::ADMIN_UI_MODULE);
    }

    /**
     * The gate core's controller runs, run early so the row can state its
     * answer instead of the admin discovering it in a modal.
     *
     * The messages are core's, deliberately: a third party may add a resolver
     * to the chain, and restating the two Nebula knows about would silently
     * drop the rest.
     *
     * @param int $customerId
     * @return array{allowed: bool, messages: string[]}
     */
    private function readGate(int $customerId): array
    {
        try {
            /** @var \Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerEnabledForCustomerInterface $gate */
            $gate = $this->objectManager->get(self::IS_ENABLED_FOR_CUSTOMER);
            $result = $gate->execute($customerId);

            return [
                'allowed' => $result->isEnabled(),
                'messages' => array_map('strval', $result->getMessages()),
            ];
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Nebula: could not read the Login as Customer gate: ' . $e->getMessage()
            );

            // Reporting a refusal is the safe direction: the row is disabled and
            // core's controller still guards the action either way.
            return [
                'allowed' => false,
                'messages' => [(string) __('Login as Customer is unavailable.')],
            ];
        }
    }

    /**
     * @param int $customerId
     * @return bool
     */
    private function isAssistanceAllowed(int $customerId): bool
    {
        try {
            /** @var \Magento\LoginAsCustomerAssistance\Api\IsAssistanceEnabledInterface $isAssistanceEnabled */
            $isAssistanceEnabled = $this->objectManager->get(self::IS_ASSISTANCE_ENABLED);

            return $isAssistanceEnabled->execute($customerId);
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Nebula: could not read the remote shopping assistance flag: ' . $e->getMessage()
            );

            return false;
        }
    }

    /**
     * Whether this administrator already has a session open as this customer.
     *
     * Scoped to the admin who is looking, because that is what core's table
     * records and what core's Close Session ends. Another admin's session is
     * not this one's to report or to end.
     *
     * @param int $customerId
     * @return bool
     */
    private function isSessionActive(int $customerId): bool
    {
        $adminId = (int) $this->adminSession->getUser()?->getId();

        if ($adminId <= 0) {
            return false;
        }

        try {
            /** @var \Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerSessionActiveInterface $isSessionActive */
            $isSessionActive = $this->objectManager->get(self::IS_SESSION_ACTIVE);

            return $isSessionActive->execute($customerId, $adminId);
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Nebula: could not read the Login as Customer session state: ' . $e->getMessage()
            );

            return false;
        }
    }

    /**
     * The store views this customer could be assisted in.
     *
     * Core asks for one only when `store_view_manual_choice_enabled` is on, and
     * ignores the parameter entirely when it is off, so this list is offered on
     * exactly the same terms. What Nebula adds is not asking when the answer
     * cannot vary: one candidate is a question with one answer.
     *
     * @param int $customerId
     * @return array<int, array{value: int, label: string}>
     */
    private function getStoreViews(int $customerId): array
    {
        try {
            $websiteId = $this->share->isGlobalScope()
                ? null
                : (int) $this->customerRepository->getById($customerId)->getWebsiteId();
        } catch (\Throwable $e) {
            $this->logger->warning(
                'Nebula: could not resolve the customer website for Login as Customer: ' . $e->getMessage()
            );

            return [];
        }

        $storeViews = [];

        foreach ($this->storeManager->getStores() as $store) {
            if ($websiteId !== null && (int) $store->getWebsiteId() !== $websiteId) {
                continue;
            }

            $storeViews[] = [
                'value' => (int) $store->getId(),
                'label' => (string) $store->getName(),
            ];
        }

        return $storeViews;
    }
}
