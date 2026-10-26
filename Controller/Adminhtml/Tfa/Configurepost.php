<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Tfa;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\TfaProviderSessionInterface;
use Magento\TwoFactorAuth\Api\TfaSessionInterface;
use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Magento\TwoFactorAuth\Model\AlertInterface;
use Psr\Log\LoggerInterface;
use Nebula\Passkey\Api\V1\AdminRegistrationVerifierInterface;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;

/**
 * Completes enrolment: verify the attestation, record the credential, activate the provider.
 *
 * Access is granted in the same request. An administrator who has just proved possession of the
 * authenticator that is now their second factor has satisfied the thing the next screen would ask
 * them for, and sending them to a challenge to repeat it immediately is a step with no question in
 * it. Magento's own providers do exactly this.
 */
class Configurepost extends AbstractPasskeyTfaAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        TfaInterface $tfa,
        BackendAuthSession $authSession,
        private readonly AdminRegistrationVerifierInterface $registrationVerifier,
        private readonly TfaSessionInterface $tfaSession,
        private readonly TfaProviderSessionInterface $tfaProviderSession,
        private readonly UserConfigManagerInterface $userConfigManager,
        private readonly AlertInterface $alert,
        private readonly LoggerInterface $logger,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context, $tfa, $authSession);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $user = $this->currentUser();

        if ($user === null || !$this->tfaProviderSession->isNewProviderConfigurationAllowed()) {
            $result->setHttpResponseCode(403);
            return $result->setData(['success' => false, 'message' => __('Enrolment is not available.')]);
        }

        $challengeToken = (string) $this->getRequest()->getParam('challengeToken', '');
        $attestationResponse = (string) $this->getRequest()->getParam('attestationResponse', '');
        $friendlyName = trim((string) $this->getRequest()->getParam('friendlyName', ''));

        if ($challengeToken === '' || $attestationResponse === '') {
            $result->setHttpResponseCode(400);
            return $result->setData(['success' => false, 'message' => __('Missing required parameters.')]);
        }

        $userId = (int) $user->getId();

        try {
            $this->registrationVerifier->verify($userId, $challengeToken, $attestationResponse, $friendlyName ?: null);
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(400);
            return $result->setData(['success' => false, 'message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // The verifier declares only LocalizedException, but it decodes JSON and drives a
            // WebAuthn library underneath, and neither of those is bound by that declaration.
            // Whatever comes out, the caller is told the same thing and the reason is written
            // down. A five-hundred that logs nothing is a failure nobody can act on, and the one
            // place it matters is the sign-in path where the reporter cannot get in to look.
            $this->logger->error(
                'Nebula passkey enrolment failed for admin user ' . $userId . ': ' . $e->getMessage(),
                ['exception' => $e]
            );
            $result->setHttpResponseCode(500);
            return $result->setData(['success' => false, 'message' => __('Could not register the passkey.')]);
        }

        $this->tfa->getProvider(Passkey::CODE)->activate($userId);
        $this->userConfigManager->setDefaultProvider($userId, Passkey::CODE);
        $this->tfaSession->grantAccess();

        $this->alert->event(
            'Nebula_Passkey',
            'Passkey enrolled as a second factor',
            AlertInterface::LEVEL_INFO,
            (string) $user->getUserName()
        );

        return $result->setData(['success' => true]);
    }

    /**
     * Enrolment only, so a second POST cannot re-run it against an account that already has it.
     */
    protected function _isAllowed()
    {
        return parent::_isAllowed() && !$this->isPasskeyActive();
    }
}
