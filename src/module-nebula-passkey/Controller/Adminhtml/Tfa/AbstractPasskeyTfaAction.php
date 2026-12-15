<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Controller\Adminhtml\AbstractAction;
use Magento\User\Model\User;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;

/**
 * The gate every screen of the passkey provider shares.
 *
 * Stated once because the four controllers below are reached by a session that has authenticated
 * but has NOT been granted, which is the one window where an admin route is half open. Each of them
 * getting the condition slightly right is how one of them ends up getting it wrong.
 */
abstract class AbstractPasskeyTfaAction extends AbstractAction
{
    public const ADMIN_RESOURCE = 'Magento_TwoFactorAuth::tfa';

    public function __construct(
        Context $context,
        protected readonly TfaInterface $tfa,
        protected readonly BackendAuthSession $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * Signed in, and this install actually offers a passkey as a second factor.
     *
     * `getProviderIsAllowed()` reads the merchant's provider list. Without it a provider a merchant
     * has turned off would still serve its own enrolment and challenge screens, which is a factor
     * nobody chose being available on the sign-in path.
     */
    protected function _isAllowed()
    {
        if (!$this->isSignedInWithAcl()) {
            return false;
        }

        return $this->tfa->getProviderIsAllowed((int) $this->currentUser()?->getId(), Passkey::CODE);
    }

    /**
     * The gate for screens that serve every provider, not the passkey alone.
     */
    protected function isSignedInWithAcl(): bool
    {
        return parent::_isAllowed() && $this->currentUser() !== null;
    }

    protected function currentUser(): ?User
    {
        if (!$this->authSession->isLoggedIn()) {
            return null;
        }

        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? $user : null;
    }

    protected function isPasskeyActive(): bool
    {
        $user = $this->currentUser();

        return $user !== null && $this->tfa->getProvider(Passkey::CODE)?->isActive((int) $user->getId()) === true;
    }
}
