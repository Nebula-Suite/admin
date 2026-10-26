<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Passkey;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;

class Rename implements HttpPostActionInterface
{
    public function __construct(
        private readonly CustomerCredentialRepositoryInterface $credentialRepository,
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
            $name = mb_substr(trim(strip_tags((string) $this->request->getParam('friendly_name', ''))), 0, 60);
            if ($name === '') {
                throw new LocalizedException(__('Passkey name cannot be empty.'));
            }

            $credential = $this->credentialRepository->getById((int) $this->request->getParam('entity_id'));

            if ($credential->getCustomerId() !== (int) $this->customerSession->getCustomerId()) {
                throw new NoSuchEntityException(__('Passkey not found.'));
            }

            $credential->setFriendlyName($name);
            $this->credentialRepository->save($credential);

            $result->setData(['success' => true, 'friendlyName' => $credential->getFriendlyName()]);
        } catch (NoSuchEntityException $e) {
            $result->setHttpResponseCode(404);
            $result->setData(['error' => __('Passkey not found.')]);
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(400);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Could not rename passkey.')]);
        }

        return $result;
    }
}
