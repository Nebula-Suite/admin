<?php

declare(strict_types=1);

namespace Nebula\Passkey\Observer;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Backend\Model\UrlInterface as BackendUrlInterface;
use Magento\User\Model\User;
use Nebula\Passkey\Model\Totp\TotpVerificationSessionInterface;
use Nebula\Passkey\Model\TwoFactor\AdminTwoStepEnforcement;

/**
 * The admin gate. An administrator with a second factor gets nowhere until they have used it.
 *
 * The mirror of {@see RequireTotpVerification}, which does this for the storefront, and it makes
 * the same two choices for the same reasons.
 *
 * WHY A PREDISPATCH OBSERVER RATHER THAN A PLUGIN ON THE LOGIN CONTROLLER
 *
 * There is more than one way to become logged in: password, passkey, and whatever a merchant's own
 * module adds. A plugin on the login controller covers exactly one of them and silently fails to
 * cover the rest, which is the worst possible failure for a gate. Predispatch sees every request
 * however the session came to exist. It is also the shape `Magento_TwoFactorAuth` uses.
 *
 * WHY IT BLOCKS EVERYTHING RATHER THAN JUST THE SENSITIVE PAGES
 *
 * Between signing in and passing the second factor the session is genuinely an administrator's: it
 * can read orders, export customers and change prices. A gate covering only some routes would leave
 * the rest reachable, which is most of what an attacker wanted. So the answer to "which routes are
 * protected" is all of them, and the allowlist exists only so somebody can reach the challenge and
 * get back out again.
 *
 * WHY LOGOUT IS ON THE ALLOWLIST
 *
 * It matters as much as the challenge does. An administrator who cannot produce a code and cannot
 * log out is stuck on one page with no exit, and the session outlives the browser tab.
 */
class RequireAdminTotpVerification implements ObserverInterface
{
    /**
     * Reachable while a second factor is outstanding.
     *
     * The challenge, the answer to it, and the ways out. The two passkey sign-in endpoints are here
     * because they are reached BEFORE a session exists; leaving them out would not gate them, it
     * would merely mean this observer redirected a request that has no administrator to redirect.
     */
    private const ALLOWED_ACTIONS = [
        'nebulapasskey_totp_challenge',
        'nebulapasskey_totp_verify',
        'nebulapasskey_auth_options',
        'nebulapasskey_auth_verify',
        'adminhtml_auth_login',
        'adminhtml_auth_logout',
        'adminhtml_auth_forgotpassword',
        'adminhtml_auth_resetpassword',
        'adminhtml_auth_resetpasswordpost',
    ];

    public function __construct(
        private readonly BackendAuthSession $authSession,
        private readonly AdminTwoStepEnforcement $enforcement,
        private readonly TotpVerificationSessionInterface $totpSession,
        private readonly ActionFlag $actionFlag,
        private readonly BackendUrlInterface $backendUrl
    ) {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->authSession->isLoggedIn()) {
            return;
        }

        if ($this->totpSession->isVerified()) {
            return;
        }

        $adminUserId = $this->currentAdminUserId();
        if ($adminUserId === null || !$this->enforcement->isRequiredFor($adminUserId)) {
            return;
        }

        $request = $observer->getEvent()->getData('request');
        if ($request === null) {
            return;
        }

        $fullActionName = strtolower((string) $request->getFullActionName());
        if (in_array($fullActionName, self::ALLOWED_ACTIONS, true)) {
            return;
        }

        // Redirect rather than deny, so somebody who followed a bookmark lands where they can act
        // rather than on an error. The action flag stops the original controller running at all;
        // without it the page is still built and its side effects still happen, and only the
        // response body is replaced.
        //
        // '1' rather than `true`: ActionFlag::set() declares its value as a string, and both are
        // read only for truthiness by Action::dispatch(). Staying inside the declared contract
        // keeps this analysable without a suppression. The storefront observer records the same.
        $controller = $observer->getEvent()->getData('controller_action');
        $this->actionFlag->set('', Action::FLAG_NO_DISPATCH, '1');

        $response = $controller?->getResponse();
        if ($response instanceof HttpResponse) {
            $response->setRedirect($this->backendUrl->getUrl('nebulapasskey/totp/challenge'));
        }
    }

    private function currentAdminUserId(): ?int
    {
        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? (int) $user->getId() : null;
    }
}
