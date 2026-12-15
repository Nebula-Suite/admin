<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaProviderSessionInterface;
use Nebula\Passkey\Controller\Adminhtml\Totp\Confirm;
use Nebula\Passkey\Model\Totp\AdminTwoStep;

/**
 * Enrolment of the authenticator app: the QR code, then the recovery codes once it is confirmed.
 *
 * Like the passkey enrolment this skips the emailed configuration token. The code typed from the
 * app proves possession of the factor being enrolled, and Magento's own "may configure a new
 * provider in this session" flag is kept.
 */
class Totpconfigure extends AbstractTotpTfaAction implements HttpGetActionInterface
{
    /**
     * @param Context $context
     * @param TfaInterface $tfa
     * @param BackendAuthSession $authSession
     * @param TfaProviderSessionInterface $tfaProviderSession
     * @param AdminTwoStep $twoStep
     */
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession,
        private readonly TfaProviderSessionInterface $tfaProviderSession,
        private readonly AdminTwoStep $twoStep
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

        // Recovery codes of an enrolment that was just confirmed; the block consumes them.
        if (is_array($this->authSession->getData(Confirm::FRESH_CODES_KEY))) {
            return $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        }

        if ($this->isTotpActive()) {
            return $this->_redirect('tfa/tfa/index');
        }

        if (!$this->tfaProviderSession->isNewProviderConfigurationAllowed()) {
            return $this->_redirect('tfa/tfa/requestconfig');
        }

        $userId = (int) $user->getId();
        if (!$this->twoStep->isEnrolling($userId)) {
            $this->twoStep->beginEnrolment($userId);
        }

        return $this->resultFactory->create(ResultFactory::TYPE_PAGE);
    }
}
