<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Passkey;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor;

class Delete implements HttpPostActionInterface
{
    /**
     * Every endpoint here manages an authenticator that can end in an admin session, so the ACL
     * resource is checked explicitly. These controllers implement ActionInterface rather than
     * extending Magento's backend Action, which is what makes them JSON endpoints rather than
     * pages, and is also why nothing checks this for them by default.
     */
    public const ADMIN_RESOURCE = 'Nebula_Passkey::passkey_manage';

    public function __construct(
        private readonly AdminCredentialRepositoryInterface $credentialRepository,
        private readonly BackendAuthSession $authSession,
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $jsonFactory,
        private readonly RequestInterface $request,
        private readonly AdminPasskeyFactor $passkeyFactor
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
            $entityId = (int) $this->request->getParam('entity_id');
            $adminUserId = (int) $this->authSession->getUser()->getId();

            $credential = $this->credentialRepository->getById($entityId);

            if ($credential->getAdminUserId() !== $adminUserId) {
                throw new LocalizedException(__('You do not have permission to delete this passkey.'));
            }

            $this->credentialRepository->delete($credential);
            $this->passkeyFactor->removed($adminUserId);
            $result->setData(['success' => true]);
        } catch (NoSuchEntityException $e) {
            $result->setHttpResponseCode(404);
            $result->setData(['error' => __('Passkey not found.')]);
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(403);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Could not delete passkey.')]);
        }

        return $result;
    }
}
