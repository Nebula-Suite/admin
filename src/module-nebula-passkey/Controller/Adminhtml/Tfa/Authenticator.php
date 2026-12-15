<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaProviderSessionInterface;
use Magento\TwoFactorAuth\Api\UserConfigTokenManagerInterface;
use Magento\TwoFactorAuth\Controller\Adminhtml\AbstractAction;
use Magento\TwoFactorAuth\Model\Provider\Engine\Google;
use Magento\User\Model\User;

/**
 * Sets up an authenticator app in this session, without waiting for the emailed link.
 *
 * Magento's own authenticator screen is kept, QR code, verification and all. It only asks for the
 * configuration token the emailed link would have carried, and this issues that token for the
 * signed-in administrator, the way Magento's gate already does for one who has a factor active.
 * The emailed link stays on the selection screen as a fallback.
 *
 * Reachable only while Magento allows a new provider in this session, which is the same condition
 * the passkey enrolment screen keeps.
 */
class Authenticator extends AbstractAction implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_TwoFactorAuth::tfa';

    /**
     * @param \Magento\Backend\App\Action\Context $context
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $tfa
     * @param \Magento\Backend\Model\Auth\Session $authSession
     * @param \Magento\TwoFactorAuth\Api\TfaProviderSessionInterface $tfaProviderSession
     * @param \Magento\TwoFactorAuth\Api\UserConfigTokenManagerInterface $tokenManager
     */
    public function __construct(
        Context $context,
        private readonly TfaInterface $tfa,
        private readonly BackendAuthSession $authSession,
        private readonly TfaProviderSessionInterface $tfaProviderSession,
        private readonly UserConfigTokenManagerInterface $tokenManager
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $user = $this->currentUser();

        if ($user === null || !$this->tfaProviderSession->isNewProviderConfigurationAllowed()) {
            return $this->_redirect('nebulapasskey/tfa/select');
        }

        $token = $this->tokenManager->issueFor((int) $user->getId());

        return $this->_redirect('tfa/google/configure', ['tfat' => $token]);
    }

    /**
     * Signed in, offered the authenticator app, and not already using it.
     *
     * @return bool
     */
    protected function _isAllowed()
    {
        if (!parent::_isAllowed()) {
            return false;
        }

        $user = $this->currentUser();
        if ($user === null) {
            return false;
        }

        $userId = (int) $user->getId();

        return $this->tfa->getProviderIsAllowed($userId, Google::CODE)
            && $this->tfa->getProvider(Google::CODE)?->isActive($userId) === false;
    }

    /**
     * @return \Magento\User\Model\User|null
     */
    private function currentUser(): ?User
    {
        if (!$this->authSession->isLoggedIn()) {
            return null;
        }

        $user = $this->authSession->getUser();

        return $user instanceof User && $user->getId() !== null ? $user : null;
    }
}
