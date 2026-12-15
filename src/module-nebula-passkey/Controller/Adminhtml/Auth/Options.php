<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Auth;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Api\V1\AdminAuthenticationOptionsInterface;

class Options implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly AdminAuthenticationOptionsInterface $authenticationOptions,
        private readonly JsonFactory $jsonFactory
    ) {}

    public function execute(): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->jsonFactory->create();

        try {
            $username = (string) $this->request->getParam('username', '');
            $optionsJson = $this->authenticationOptions->generate($username ?: null);
            $result->setData(json_decode($optionsJson, true));
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(429);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Could not generate passkey options.')]);
        }

        return $result;
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }
}
