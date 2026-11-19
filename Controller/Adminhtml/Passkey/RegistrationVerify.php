<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Passkey;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\AdminRegistrationVerifierInterface;
use Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor;
use Nebula\Passkey\Model\TwoFactor\AdminTwoFactorBridge;

class RegistrationVerify implements HttpPostActionInterface
{
    /**
     * Every endpoint here manages an authenticator that can end in an admin session, so the ACL
     * resource is checked explicitly. These controllers implement ActionInterface rather than
     * extending Magento's backend Action, which is what makes them JSON endpoints rather than
     * pages, and is also why nothing checks this for them by default.
     */
    public const ADMIN_RESOURCE = 'Nebula_Passkey::passkey_manage';

    public function __construct(
        private readonly AdminRegistrationVerifierInterface $registrationVerifier,
        private readonly BackendAuthSession $authSession,
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $jsonFactory,
        private readonly RequestInterface $request,
        private readonly AdminPasskeyFactor $passkeyFactor,
        private readonly AdminTwoFactorBridge $twoFactorBridge
    ) {
    }

    public function execute(): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->jsonFactory->create();

        if (!$this->authSession->isLoggedIn()) {
            $result->setHttpResponseCode(401);
            $result->setData(['error' => __('Authentication required.')]);
            return $result;
        }

        if (!$this->authorization->isAllowed(self::ADMIN_RESOURCE)) {
            $result->setHttpResponseCode(403);
            $result->setData(['error' => __('You are not allowed to manage passkeys.')]);
            return $result;
        }

        try {
            $adminUserId = (int) $this->authSession->getUser()->getId();
            $challengeToken = (string) $this->request->getParam('challengeToken', '');
            $attestationResponse = (string) $this->request->getParam('attestationResponse', '');
            $friendlyName = (string) $this->request->getParam('friendlyName', '');

            if ($challengeToken === '' || $attestationResponse === '') {
                throw new LocalizedException(__('Missing required parameters.'));
            }

            $credential = $this->registrationVerifier->verify(
                $adminUserId,
                $challengeToken,
                $attestationResponse,
                $friendlyName ?: null
            );

            $this->passkeyFactor->registered($adminUserId);
            // The provider is active from here on, and this session just proved possession of the
            // authenticator. Without the grant Magento's gate challenges the very next request.
            $this->twoFactorBridge->grantAfterRegistration();

            $result->setData([
                'success' => true,
                'credential' => [
                    'entityId' => $credential->getEntityId(),
                    'friendlyName' => $credential->getFriendlyName(),
                    'createdAt' => $credential->getCreatedAt(),
                ],
            ]);
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(400);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Passkey registration failed.')]);
        }

        return $result;
    }
}
