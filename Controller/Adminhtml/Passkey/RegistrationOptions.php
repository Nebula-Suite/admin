<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Passkey;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\AdminRegistrationOptionsInterface;

class RegistrationOptions implements HttpPostActionInterface
{
    /**
     * Every endpoint here manages an authenticator that can end in an admin session, so the ACL
     * resource is checked explicitly. These controllers implement ActionInterface rather than
     * extending Magento's backend Action, which is what makes them JSON endpoints rather than
     * pages, and is also why nothing checks this for them by default.
     */
    public const ADMIN_RESOURCE = 'Nebula_Passkey::passkey_manage';

    public function __construct(
        private readonly AdminRegistrationOptionsInterface $registrationOptions,
        private readonly BackendAuthSession $authSession,
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $jsonFactory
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
            $optionsJson = $this->registrationOptions->generate($adminUserId);
            $result->setData(json_decode($optionsJson, true));
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(400);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Could not generate registration options.')]);
        }

        return $result;
    }
}
