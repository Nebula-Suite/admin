<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\DataObjectFactory;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Magento\TwoFactorAuth\Model\AlertInterface;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;

/**
 * Answers the challenge. A verified assertion grants the session; anything else says so and grants
 * nothing.
 */
class Authpost extends AbstractPasskeyTfaAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession,
        private readonly Passkey $engine,
        private readonly TfaSessionInterface $tfaSession,
        private readonly DataObjectFactory $dataObjectFactory,
        private readonly AlertInterface $alert,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context, $tfa, $authSession);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $user = $this->currentUser();

        if ($user === null) {
            $result->setHttpResponseCode(403);
            return $result->setData(['success' => false]);
        }

        $request = $this->dataObjectFactory->create([
            'data' => [
                'challengeToken' => (string) $this->getRequest()->getParam('challengeToken', ''),
                'assertionResponse' => (string) $this->getRequest()->getParam('assertionResponse', ''),
            ],
        ]);

        try {
            $verified = $this->engine->verify($user, $request);
        } catch (\Exception $e) {
            // The reason a WebAuthn assertion failed is not something to hand back to whoever sent
            // it. It is recorded, and the caller is told the same thing every failure is told.
            $this->alert->event(
                'Nebula_Passkey',
                'Passkey second factor error',
                AlertInterface::LEVEL_ERROR,
                (string) $user->getUserName(),
                $e->getMessage()
            );
            $verified = false;
        }

        if (!$verified) {
            $result->setHttpResponseCode(401);
            return $result->setData([
                'success' => false,
                'message' => __('That passkey could not be verified. Try again.'),
            ]);
        }

        $this->tfaSession->grantAccess();

        return $result->setData(['success' => true]);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->isPasskeyActive();
    }
}
