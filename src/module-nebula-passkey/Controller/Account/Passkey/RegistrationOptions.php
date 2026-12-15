<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Passkey;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Passkey\Model\Customer\RegistrationService;

/**
 * Start enrolling an authenticator against the signed-in customer.
 *
 * No CSRF exemption, unlike the two login endpoints: this runs under a live customer session, so
 * Magento's form key validation applies and the page sends one.
 */
class RegistrationOptions implements HttpPostActionInterface
{
    public function __construct(
        private readonly RegistrationService $registrationService,
        private readonly CustomerSession $customerSession,
        private readonly JsonFactory $jsonFactory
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
            $result->setData(json_decode($this->registrationService->createOptions($customerId), true));
        } catch (LocalizedException $e) {
            $result->setHttpResponseCode(400);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Exception $e) {
            $result->setHttpResponseCode(500);
            $result->setData(['error' => __('Could not start passkey registration.')]);
        }

        return $result;
    }
}
