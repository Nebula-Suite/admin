<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer\Frontend;

use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\Factory as MessageFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Nebula\Theme\Setup\Patch\Data\AddMustChangePasswordAttribute;

/**
 * A customer signed in on a password an employee chose replaces it before doing
 * anything else.
 *
 * Same shape as core's own `ForceAdminPasswordChangeObserver`, which does this
 * for administrators on `controller_action_predispatch`. Customers have no
 * equivalent: Magento can email a reset link, which may or may not be used, and
 * it can lock an account, which stops the customer entirely. Nothing sits in
 * between, and in between is where a support call leaves an account.
 *
 * The allow list is the part to get right. It has to contain everything needed
 * to complete the change and to leave: the edit form, its post, sign-out, and
 * the section-load endpoint the storefront calls for private content. Redirect
 * that last one and the page's own header breaks while the customer is trying
 * to comply.
 */
class ForceCustomerPasswordChange implements ObserverInterface
{
    private const CHANGE_PASSWORD_PATH = 'customer/account/edit';

    /**
     * Full action names that must stay reachable while the flag is set.
     *
     * @var array<int, string>
     */
    private const ALLOWED = [
        'customer_account_edit',
        'customer_account_editpost',
        'customer_account_logout',
        'customer_account_logoutsuccess',
        'customer_section_load',
        'customer_account_createpassword',
        'customer_account_createpasswordpost',
    ];

    /**
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Magento\Customer\Model\CustomerRegistry $customerRegistry
     * @param \Magento\Framework\App\Response\RedirectInterface $redirect
     * @param \Magento\Framework\App\ActionFlag $actionFlag
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Magento\Framework\Message\Factory $messageFactory
     */
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRegistry $customerRegistry,
        private readonly RedirectInterface $redirect,
        private readonly ActionFlag $actionFlag,
        private readonly ManagerInterface $messageManager,
        private readonly MessageFactory $messageFactory
    ) {
    }

    /**
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        if (!$this->customerSession->isLoggedIn()) {
            return;
        }

        $request = $observer->getEvent()->getData('request');

        if ($request === null) {
            return;
        }

        $action = strtolower((string) $request->getFullActionName());

        if (in_array($action, self::ALLOWED, true)) {
            return;
        }

        if (!$this->mustChangePassword((int) $this->customerSession->getCustomerId())) {
            return;
        }

        // addUniqueMessages, not addNoticeMessage. The gate fires on every blocked
        // request and messages survive in the session until they are rendered, so
        // a customer who follows two links before reading anything arrives at the
        // form with the same sentence stacked twice.
        $this->messageManager->addUniqueMessages([
            $this->messageFactory->create(
                MessageInterface::TYPE_NOTICE,
                (string) __('Your password was set by our team. Please choose your own before you continue.')
            ),
        ]);

        $controller = $observer->getEvent()->getData('controller_action');

        $this->actionFlag->set('', 'no-dispatch', '1');
        $this->redirect->redirect(
            $controller->getResponse(),
            self::CHANGE_PASSWORD_PATH,
            ['changepass' => 1]
        );
    }

    /**
     * Reads the flag from the registry's customer model. The registry shares one
     * load per request with core and skips the CustomerRepositoryInterface plugin
     * chain, which extensions turn into a query on every call.
     *
     * @param int $customerId
     * @return bool
     */
    private function mustChangePassword(int $customerId): bool
    {
        if ($customerId <= 0) {
            return false;
        }

        try {
            $customer = $this->customerRegistry->retrieve((string) $customerId);
        } catch (NoSuchEntityException $e) {
            return false;
        }

        return (bool) $customer->getData(AddMustChangePasswordAttribute::ATTRIBUTE);
    }
}
