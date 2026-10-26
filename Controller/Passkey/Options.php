<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Passkey;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Model\Customer\AuthenticationService;

/**
 * Start a storefront passkey sign-in.
 *
 * Reached before there is a session, so the form key exemption is correct and necessary: there is
 * no session to protect and nothing a cross-site request could ride on. The throttle inside the
 * service is what stands in for it.
 */
class Options implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly AuthenticationService $authenticationService,
        private readonly JsonFactory $jsonFactory
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();

        try {
            $email = trim((string) $this->request->getParam('email', ''));
            $result->setData(json_decode($this->authenticationService->createOptions($email ?: null), true));
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(429);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Could not start passkey sign-in.')]);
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
