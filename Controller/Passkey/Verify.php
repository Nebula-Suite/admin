<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Passkey;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\UrlInterface;
use Psr\Log\LoggerInterface;
use Nebula\Passkey\Model\Customer\AuthenticationService;
use Nebula\Passkey\Model\Totp\PasskeySatisfiesTotp;

/**
 * Finish a storefront passkey sign-in and seat the session.
 *
 * The session handling mirrors what Magento\Customer\Controller\Account\LoginPost does after a
 * successful password check, because everything downstream of login assumes it happened: the
 * session id is regenerated (a fixation defence the passkey path would otherwise skip), the quote
 * is carried over so a guest cart survives signing in, and `customer_data_object_login` is
 * dispatched because other modules hang persistence, wishlist merging and segmentation off it.
 */
class Verify implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly AuthenticationService $authenticationService,
        private readonly CustomerSession $customerSession,
        private readonly PasskeySatisfiesTotp $passkeySatisfiesTotp,
        private readonly EventManager $eventManager,
        private readonly JsonFactory $jsonFactory,
        private readonly UrlInterface $url,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();

        try {
            $challengeToken = (string) $this->request->getParam('challengeToken', '');
            $assertionResponse = (string) $this->request->getParam('assertionResponse', '');

            if ($challengeToken === '' || $assertionResponse === '') {
                throw new AuthenticationException(__('Missing required parameters.'));
            }

            $authResult = $this->authenticationService->verify($challengeToken, $assertionResponse);
            $customer = $authResult->customer;

            $this->customerSession->setCustomerDataAsLoggedIn($customer);
            $this->customerSession->regenerateId();

            // After the session exists and after the id is regenerated, because the verified flag
            // lives on that session and regenerating clears it. A false answer is not a failure:
            // the customer then meets the ordinary second-factor challenge, which is what should
            // happen when the assertion proved presence but not the person.
            $this->passkeySatisfiesTotp->grantIfPasskeyCountsAsTwoFactors(
                (int) $customer->getId(),
                $authResult->userVerified
            );

            $this->eventManager->dispatch('customer_data_object_login', ['customer' => $customer]);

            $result->setData([
                'success' => true,
                'redirectUrl' => $this->url->getUrl('customer/account'),
            ]);
        } catch (AuthenticationException $e) {
            $result->setHttpResponseCode(401);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->critical('Passkey customer verify error: ' . $e->getMessage(), [
                'class' => get_class($e),
            ]);
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Passkey verification failed.')]);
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
