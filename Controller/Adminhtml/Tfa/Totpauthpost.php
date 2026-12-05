<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\DataObjectFactory;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;

/**
 * Answers the challenge. An authenticator code or a recovery code grants the session; anything
 * else says so and grants nothing.
 */
class Totpauthpost extends AbstractTotpTfaAction implements HttpPostActionInterface
{
    /**
     * @param Context $context
     * @param TfaInterface $tfa
     * @param BackendAuthSession $authSession
     * @param Totp $engine
     * @param TfaSessionInterface $tfaSession
     * @param DataObjectFactory $dataObjectFactory
     */
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession,
        private readonly Totp $engine,
        private readonly TfaSessionInterface $tfaSession,
        private readonly DataObjectFactory $dataObjectFactory
    ) {
        parent::__construct($context, $tfa, $authSession);
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $user = $this->currentUser();
        if ($user === null) {
            return $this->_redirect('tfa/tfa/index');
        }

        $request = $this->dataObjectFactory->create([
            'data' => ['tfa_code' => (string) $this->getRequest()->getParam('code', '')],
        ]);

        if (!$this->engine->verify($user, $request)) {
            $this->messageManager->addErrorMessage(__('That code was not correct. Try again.'));

            return $this->_redirect('nebulapasskey/tfa/totpauth');
        }

        $this->tfaSession->grantAccess();

        return $this->_redirect('adminhtml/dashboard');
    }

    /**
     * @return bool
     */
    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->isTotpActive();
    }
}
