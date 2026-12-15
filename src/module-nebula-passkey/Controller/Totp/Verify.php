<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Totp;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Passkey\Model\Totp\TotpVerificationService;

/**
 * The submitted code, or a recovery code.
 *
 * One endpoint for both, because the customer is answering one question ("prove it is you") and
 * splitting it would mean two forms and a choice nobody wants to make while locked out.
 */
class Verify extends Action implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly TotpVerificationService $verificationService
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();

        if (!$this->customerSession->isLoggedIn()) {
            return $redirect->setPath('customer/account/login');
        }

        $customerId = (int) $this->customerSession->getCustomerId();
        $code = (string) $this->getRequest()->getParam('code', '');

        $outcome = $this->verificationService->verify($customerId, $code);

        if ($outcome->accepted) {
            if ($outcome->recoveryCodeUsed) {
                $this->messageManager->addWarningMessage(
                    __(
                        'You signed in with a recovery code. %1 remain. Generate a new set from '
                        . 'My Account if you are running low.',
                        $outcome->recoveryCodesRemaining
                    )
                );
            }

            return $redirect->setPath('customer/account');
        }

        // One message for a wrong code, a spent code and a rate-limited attempt alike. Telling
        // somebody that the code was RIGHT but already used confirms they have the right secret.
        $this->messageManager->addErrorMessage($outcome->message);

        return $redirect->setPath('nebulapasskey/totp/challenge');
    }
}
