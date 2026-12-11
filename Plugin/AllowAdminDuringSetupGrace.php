<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin;

use Closure;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Event\Observer;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Observer\ControllerActionPredispatch;
use Magento\User\Model\User;
use Nebula\Passkey\Model\TwoFactor\AdminSetupGate;

/**
 * Lets a new administrator into the admin with a password alone while their setup grace lasts.
 *
 * Magento's gate is skipped only for an administrator who has no active second factor and whose
 * window is still open, and it is decided again on every request, so the gate comes back on the
 * first request after the window closes. Two-factor screens still go through the gate as before,
 * because it reads the emailed configuration token on the way in.
 */
class AllowAdminDuringSetupGrace
{
    /**
     * @param \Magento\Backend\Model\Auth\Session $authSession
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $tfa
     * @param \Nebula\Passkey\Model\TwoFactor\AdminSetupGate $setupGate
     */
    public function __construct(
        private readonly BackendAuthSession $authSession,
        private readonly TfaInterface $tfa,
        private readonly AdminSetupGate $setupGate
    ) {
    }

    /**
     * @param \Magento\TwoFactorAuth\Observer\ControllerActionPredispatch $subject
     * @param \Closure $proceed
     * @param \Magento\Framework\Event\Observer $observer
     * @return mixed
     */
    public function aroundExecute(ControllerActionPredispatch $subject, Closure $proceed, Observer $observer)
    {
        $request = $observer->getEvent()->getData('request');
        $fullActionName = $request !== null ? (string) $request->getFullActionName() : '';

        if (in_array($fullActionName, $this->tfa->getAllowedUrls(), true) || !$this->isInGrace()) {
            return $proceed($observer);
        }

        return null;
    }

    /**
     * @return bool
     */
    private function isInGrace(): bool
    {
        if (!$this->authSession->isLoggedIn()) {
            return false;
        }

        $user = $this->authSession->getUser();

        return $user instanceof User && $this->setupGate->loginGraceSecondsLeft($user, time()) > 0;
    }
}
