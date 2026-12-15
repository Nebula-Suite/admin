<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaProviderSessionInterface;
use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Nebula\Passkey\Controller\Adminhtml\Totp\Confirm;
use Nebula\Passkey\Model\Totp\AdminTwoStep;
use Nebula\Passkey\Model\TwoFactor\AdminTotpFactor;

/**
 * Confirms the first code from the app. A correct code turns the provider on, grants this session
 * and hands the recovery codes to the page that shows them once.
 */
class Totpconfigurepost extends AbstractTotpTfaAction implements HttpPostActionInterface
{
    /**
     * @param Context $context
     * @param TfaInterface $tfa
     * @param BackendAuthSession $authSession
     * @param TfaProviderSessionInterface $tfaProviderSession
     * @param TfaSessionInterface $tfaSession
     * @param AdminTwoStep $twoStep
     * @param AdminTotpFactor $totpFactor
     */
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession,
        private readonly TfaProviderSessionInterface $tfaProviderSession,
        private readonly TfaSessionInterface $tfaSession,
        private readonly AdminTwoStep $twoStep,
        private readonly AdminTotpFactor $totpFactor
    ) {
        parent::__construct($context, $tfa, $authSession);
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        $user = $this->currentUser();
        if ($user === null || !$this->tfaProviderSession->isNewProviderConfigurationAllowed()) {
            return $this->_redirect('tfa/tfa/index');
        }

        $userId = (int) $user->getId();
        $codes = $this->twoStep->confirmEnrolment($userId, (string) $this->getRequest()->getParam('code', ''));

        if ($codes === null) {
            $this->messageManager->addErrorMessage(
                __('That code was not correct. Check your authenticator app and try again.')
            );

            return $this->_redirect('nebulapasskey/tfa/totpconfigure');
        }

        $this->authSession->setData(Confirm::FRESH_CODES_KEY, $codes);
        $this->totpFactor->confirmed($userId);
        $this->tfaSession->grantAccess();

        return $this->_redirect('nebulapasskey/tfa/totpconfigure');
    }
}
