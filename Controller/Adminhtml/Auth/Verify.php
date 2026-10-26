<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Adminhtml\Auth;

use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Backend\Model\UrlInterface as BackendUrl;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\AuthenticationException;
use Psr\Log\LoggerInterface;
use Nebula\Passkey\Api\V1\AdminAuthenticationVerifierInterface;
use Nebula\Passkey\Model\Authentication\AdminAccountGuard;
use Nebula\Passkey\Model\Authentication\AdminUserLoader;
use Nebula\Passkey\Model\Totp\PasskeySatisfiesTotp;
use Nebula\Passkey\Model\TwoFactor\AdminTwoFactorBridge;

class Verify implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly AdminAuthenticationVerifierInterface $authenticationVerifier,
        private readonly AdminUserLoader $adminUserLoader,
        private readonly AdminAccountGuard $accountGuard,
        private readonly BackendAuthSession $backendAuthSession,
        private readonly AdminTwoFactorBridge $twoFactorBridge,
        private readonly PasskeySatisfiesTotp $passkeySatisfiesTotp,
        private readonly JsonFactory $jsonFactory,
        private readonly BackendUrl $backendUrl,
        private readonly LoggerInterface $logger
    ) {}

    public function execute(): \Magento\Framework\Controller\Result\Json
    {
        $result = $this->jsonFactory->create();

        try {
            $challengeToken = (string) $this->request->getParam('challengeToken', '');
            $assertionResponse = (string) $this->request->getParam('assertionResponse', '');

            if ($challengeToken === '' || $assertionResponse === '') {
                throw new AuthenticationException(__('Missing required parameters.'));
            }

            $authResult = $this->authenticationVerifier->verify($challengeToken, $assertionResponse);

            $adminUser = $this->adminUserLoader->loadById($authResult->getAdminUserId());
            if ($adminUser === null) {
                throw new AuthenticationException(__('Admin user not found.'));
            }

            // The verifier has already asserted this, on the user it verified against. Repeating it
            // on the user this controller is about to seat is the point: `setUser()` is the line
            // where an unauthenticated request becomes an admin session, and the check belongs on
            // the value being passed to it rather than on one derived earlier.
            $this->accountGuard->assertMayAuthenticate($adminUser);

            $this->backendAuthSession->setUser($adminUser);
            $this->backendAuthSession->processLogin();

            // After the session exists, because granting the two-factor session writes into it.
            // A false answer here is not a failure: Magento_TwoFactorAuth's predispatch observer
            // then redirects to its own screen, which is what should happen when the assertion
            // proved presence but not the person.
            $this->twoFactorBridge->grantIfPasskeyCountsAsTwoFactors($authResult->wasUserVerified());

            // And the same question for THIS module's own admin second factor, which is a separate
            // one from Magento's and can be in force when Magento's module is not installed at all.
            // Two calls rather than one, because they answer to two different gates: the bridge
            // grants Magento's TFA session, this marks Nebula's. Both read a flag, both refuse an
            // assertion that only proved presence, and neither knows about the other.
            $this->passkeySatisfiesTotp->grantIfPasskeyCountsAsTwoFactors(
                (int) $adminUser->getId(),
                $authResult->wasUserVerified()
            );

            $result->setData([
                'success' => true,
                'redirectUrl' => $this->backendUrl->getUrl('adminhtml/dashboard/index'),
            ]);
        } catch (AuthenticationException $e) {
            $result->setHttpResponseCode(401);
            $result->setData(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->critical('Passkey verify error: ' . $e->getMessage(), ['class' => get_class($e)]);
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
