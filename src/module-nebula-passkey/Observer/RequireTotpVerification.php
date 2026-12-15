<?php

declare(strict_types=1);

namespace Nebula\Passkey\Observer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\UrlInterface;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\Totp\TotpSession;

/**
 * The gate. A customer with a second factor gets nowhere until they have used it.
 *
 * WHY A PREDISPATCH OBSERVER RATHER THAN A PLUGIN ON THE LOGIN CONTROLLER
 *
 * This is the shape `Magento_TwoFactorAuth` uses for the admin, and the reason is the same: there
 * is more than one way to become logged in. Password, passkey, and whatever a merchant's own module
 * adds. A plugin on `Account\LoginPost` covers exactly one of them and silently fails to cover the
 * rest, which is the worst possible failure for a gate. Predispatch sees every request however the
 * session came to exist.
 *
 * WHY IT BLOCKS EVERYTHING RATHER THAN JUST THE ACCOUNT PAGES
 *
 * Between signing in and passing the second factor the session is genuinely logged in: it has the
 * customer's cart, their addresses, their saved payment methods and one-click checkout. A gate that
 * only covered `customer/*` would leave all of that reachable, which is most of what an attacker
 * wanted. So the answer to "which routes are protected" is all of them, and the allowlist below is
 * short and exists only so the customer can reach the challenge and get back out.
 *
 * WHAT IT DELIBERATELY DOES NOT DO
 *
 * It never fires for a guest, and never for a customer who has not finished enrolling. An
 * unconfirmed enrolment is somebody who scanned a QR code and closed the tab, and treating that as
 * an active second factor would lock them out of their own account with no way back in.
 */
class RequireTotpVerification implements ObserverInterface
{
    /**
     * Reachable while a second factor is outstanding.
     *
     * The challenge itself, and the ways out. Logout matters as much as the challenge: a customer
     * who cannot produce a code and cannot log out is stuck on one page with no exit, and the
     * session outlives the browser tab.
     */
    private const ALLOWED_ACTIONS = [
        'nebulapasskey_totp_challenge',
        'nebulapasskey_totp_verify',
        'customer_account_logout',
        'customer_account_logoutsuccess',
        'customer_account_login',
        'customer_account_loginpost',
    ];

    private const SECTION_LOAD_ACTION = 'customer_section_load';

    public function __construct(
        private readonly CustomerSession $customerSession,
        private readonly TotpSecretStorage $secretStorage,
        private readonly TotpSession $totpSession,
        private readonly ActionFlag $actionFlag,
        private readonly UrlInterface $url
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->customerSession->isLoggedIn()) {
            return;
        }

        if ($this->totpSession->isVerified()) {
            return;
        }

        $customerId = (int) $this->customerSession->getCustomerId();

        if (!$this->secretStorage->isConfirmed($customerId)) {
            return;
        }

        $action = $observer->getEvent()->getData('request');
        if ($action === null) {
            return;
        }

        $fullActionName = strtolower((string) $action->getFullActionName());
        if ($fullActionName === self::SECTION_LOAD_ACTION) {
            $this->answerSectionLoadEmpty($observer);

            return;
        }

        if (in_array($fullActionName, self::ALLOWED_ACTIONS, true)) {
            return;
        }

        // Redirect rather than deny, so a customer who followed a bookmark lands somewhere they can
        // act rather than on an error. The action flag stops the original controller running at all;
        // without it the page is still built and its side effects still happen, and only the
        // response body is replaced.
        //
        // '1' rather than the `true` Magento's own TFA observer passes: ActionFlag::set() declares
        // its value as a string, and both are read only for truthiness by
        // Magento\Framework\App\Action\Action::dispatch(). Staying inside the declared contract
        // keeps this analysable without a suppression.
        $controller = $observer->getEvent()->getData('controller_action');
        $this->actionFlag->set('', Action::FLAG_NO_DISPATCH, '1');

        // The concrete response, because setRedirect() lives there and not on ResponseInterface.
        $response = $controller?->getResponse();
        if ($response instanceof HttpResponse) {
            $response->setRedirect($this->url->getUrl('nebulapasskey/totp/challenge'));
        }
    }

    /**
     * Answers the private content request with no sections instead of the challenge redirect.
     *
     * The sections hold the cart, saved addresses and card summaries, which a session that has not
     * passed the second factor must not receive. An empty answer lets the header render as a guest
     * while the challenge is open. The no-store headers are the ones the section controller sets, so a
     * full page cache never keeps the empty answer for a customer who has since verified.
     */
    private function answerSectionLoadEmpty(Observer $observer): void
    {
        $this->actionFlag->set('', Action::FLAG_NO_DISPATCH, '1');

        $response = $observer->getEvent()->getData('controller_action')?->getResponse();
        if ($response instanceof HttpResponse) {
            $response->setHttpResponseCode(200);
            $response->setHeader('Content-Type', 'application/json', true);
            $response->setHeader('Cache-Control', 'max-age=0, must-revalidate, no-cache, no-store', true);
            $response->setHeader('Pragma', 'no-cache', true);
            $response->setBody('{}');
        }
    }
}
