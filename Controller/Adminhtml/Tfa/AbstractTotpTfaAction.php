<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Controller\Adminhtml\AbstractAction;
use Magento\User\Model\User;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;

/**
 * The gate every screen of the authenticator provider shares.
 *
 * Like the passkey screens these are reached by a session that has signed in but has not been
 * granted, so the condition is stated once: signed in, and the install offers this provider.
 */
abstract class AbstractTotpTfaAction extends AbstractAction
{
    public const ADMIN_RESOURCE = 'Magento_TwoFactorAuth::tfa';

    /**
     * @param Context $context
     * @param TfaInterface $tfa
     * @param BackendAuthSession $authSession
     */
    public function __construct(
        Context $context,
        protected readonly TfaInterface $tfa,
        protected readonly BackendAuthSession $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * @return bool
     */
    protected function _isAllowed()
    {
        if (!parent::_isAllowed()) {
            return false;
        }

        $user = $this->currentUser();

        return $user !== null && $this->tfa->getProviderIsAllowed((int) $user->getId(), Totp::CODE);
    }

    /**
     * @return User|null
     */
    protected function currentUser(): ?User
    {
        if (!$this->authSession->isLoggedIn()) {
            return null;
        }

        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? $user : null;
    }

    /**
     * @return bool
     */
    protected function isTotpActive(): bool
    {
        $user = $this->currentUser();

        return $user !== null && $this->tfa->getProvider(Totp::CODE)?->isActive((int) $user->getId()) === true;
    }
}
