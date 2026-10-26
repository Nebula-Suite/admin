<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Passkey;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\App\RequestInterface;
use Nebula\Passkey\Model\Customer\RegistrationService;

class RegistrationVerify implements HttpPostActionInterface
{
    public function __construct(
        private readonly RegistrationService $registrationService,
        private readonly CustomerSession $customerSession,
        private readonly JsonFactory $jsonFactory,
        private readonly RequestInterface $request
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();

        if (!$this->customerSession->isLoggedIn()) {
            $result->setHttpResponseCode(401);
            $result->setData(['error' => __('Please sign in first.')]);
            return $result;
        }

        try {
            $customerId = (int) $this->customerSession->getCustomerId();
            $challengeToken = (string) $this->request->getParam('challengeToken', '');
            $attestationResponse = (string) $this->request->getParam('attestationResponse', '');
            $friendlyName = (string) $this->request->getParam('friendlyName', '');

            if ($challengeToken === '' || $attestationResponse === '') {
                throw new LocalizedException(__('Missing required parameters.'));
            }

            $credential = $this->registrationService->verify(
                $customerId,
                $challengeToken,
                $attestationResponse,
                $friendlyName ?: null
            );

            $result->setData([
                'success' => true,
                'credential' => [
                    'entityId' => $credential->getEntityId(),
                    'friendlyName' => $credential->getFriendlyName(),
                    'createdAt' => $credential->getCreatedAt(),
                    'lastUsedAt' => $credential->getLastUsedAt(),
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
