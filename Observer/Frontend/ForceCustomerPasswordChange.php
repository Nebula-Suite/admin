<?php

declare(strict_types=1);

namespace Nebula\Theme\Observer\Frontend;

use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Response\RedirectInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResponseInterface;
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
 *
 * Everything under Nebula_Passkey (`nebulapasskey_*`) stays reachable too: the
 * passkey and two-factor setup pages and their AJAX endpoints, the login-time
 * TOTP challenge and the enrolment page. That module has its own predispatch
 * gate that sends customers to enrolment or the TOTP challenge; if this gate
 * redirected those pages back to the password form, the two gates would bounce
 * a customer between them forever. Setting up a passkey or TOTP does not clear
 * the flag; only a new password does (ClearMustChangePasswordOnSelfService).
 *
 * The gate redirects page loads only. A GET the browser makes for a subresource
 * (speculation rules, fetch/XHR for JSON) is let through: answering it with a
 * redirect to an HTML form breaks the page the customer is on and protects
 * nothing, because the next navigation is gated anyway. POSTs are always gated.
 */
class ForceCustomerPasswordChange implements ObserverInterface
{
    private const CHANGE_PASSWORD_PATH = 'customer/account/edit';

    private const CHANGE_PASSWORD_ACTION = 'customer_account_edit';

    /**
     * Full action name prefix of Nebula_Passkey's storefront route.
     */
    private const ALLOWED_PREFIX = 'nebulapasskey_';

    /**
     * Sec-Fetch-Dest values that mean the browser is loading a page.
     *
     * @var array<int, string>
     */
    private const PAGE_DESTINATIONS = ['document', 'iframe', 'frame', 'embed', 'object'];

    /**
     * Full action names that must stay reachable while the flag is set.
     *
     * @var array<int, string>
     */
    private const ALLOWED = [
        'customer_account_editpost',
        'customer_account_logout',
        'customer_account_logoutsuccess',
        'customer_section_load',
        'customer_account_createpassword',
        'customer_account_createpasswordpost',
        'customer_account_resetpasswordpost',
        'nft_speculation_rules',
    ];

    /**
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Magento\Customer\Model\CustomerRegistry $customerRegistry
     * @param \Magento\Framework\App\Response\RedirectInterface $redirect
     * @param \Magento\Framework\App\ActionFlag $actionFlag
     * @param \Magento\Framework\Message\ManagerInterface $messageManager
     * @param \Magento\Framework\Message\Factory $messageFactory
     * @param \Magento\Framework\App\ResponseInterface $response
     */
    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly CustomerRegistry $customerRegistry,
        private readonly RedirectInterface $redirect,
        private readonly ActionFlag $actionFlag,
        private readonly ManagerInterface $messageManager,
        private readonly MessageFactory $messageFactory,
        private readonly ResponseInterface $response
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

        // The form itself is allowed, but a flagged customer who opens it directly
        // (a bookmark, the account menu) must still read why and what happens next.
        if ($action === self::CHANGE_PASSWORD_ACTION) {
            if (
                $this->isPageRequest($request)
                && $this->mustChangePassword((int) $this->customerSession->getCustomerId())
            ) {
                $this->addNotice();
            }

            return;
        }

        if (in_array($action, self::ALLOWED, true) || str_starts_with($action, self::ALLOWED_PREFIX)) {
            return;
        }

        if (!$this->isPageRequest($request)) {
            return;
        }

        if (!$this->mustChangePassword((int) $this->customerSession->getCustomerId())) {
            return;
        }

        $this->addNotice();

        $this->actionFlag->set('', 'no-dispatch', '1');
        // The shared response, not the controller's: only AbstractAction has
        // getResponse(), and controllers that implement ActionInterface alone
        // (every B2B company-account page) do not.
        $this->redirect->redirect(
            $this->response,
            self::CHANGE_PASSWORD_PATH,
            ['changepass' => 1]
        );
    }

    /**
     * Why the customer is here and that saving signs them out, so the login page
     * that follows does not read as a lost session.
     *
     * @return void
     */
    private function addNotice(): void
    {
        // addUniqueMessages, not addNoticeMessage. The gate fires on every blocked
        // request and messages survive in the session until they are rendered, so
        // a customer who follows two links before reading anything arrives at the
        // form with the same sentence stacked twice.
        $this->messageManager->addUniqueMessages([
            $this->messageFactory->create(
                MessageInterface::TYPE_NOTICE,
                (string) __('Your password was set by our team. Please choose your own before you continue.')
                    . ' '
                    . (string) __('After saving you will be logged out; log in again with your new password.')
            ),
        ]);
    }

    /**
     * True unless the request is a GET for something other than a page.
     *
     * Sec-Fetch-Dest is the browser's own statement of what it is loading. Without
     * it (an older client, curl), an Accept header that names a non-HTML type is
     * the fallback. With neither the request counts as a page, so the default
     * stays gated.
     *
     * @param object $request The event's request; anything but HTTP counts as a page.
     * @return bool
     */
    private function isPageRequest(object $request): bool
    {
        if (!$request instanceof HttpRequest) {
            return true;
        }

        $method = strtoupper((string) $request->getMethod());

        if ($method !== 'GET' && $method !== 'HEAD') {
            return true;
        }

        $destination = strtolower(trim((string) $request->getHeader('Sec-Fetch-Dest')));

        if ($destination !== '') {
            return in_array($destination, self::PAGE_DESTINATIONS, true);
        }

        $accept = strtolower(trim((string) $request->getHeader('Accept')));

        if ($accept === '' || str_contains($accept, 'text/html') || str_contains($accept, '*/*')) {
            return true;
        }

        return false;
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
