<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Totp;

use Magento\Customer\Controller\AccountInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\Totp\TotpSession;
use Nebula\Passkey\Model\Totp\TotpVerificationService;

/**
 * Turn the second factor off.
 *
 * Guarded by the factor itself: the customer has to produce a current code or a recovery code to
 * remove it. Without that, anyone who reaches an unlocked browser can strip the protection in one
 * click, which makes the whole feature decorative. It is the same rule every serious implementation
 * applies, and it is why the form on the account page asks for a code.
 */
class Disable extends Action implements AccountInterface, HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly TotpSecretStorage $secretStorage,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly TotpVerificationService $verificationService,
        private readonly TotpSession $totpSession
    ) {
        parent::__construct($context);
    }

    // Nullable: see the note in Totp/Index.php — the customer auth plugin returns null for guests.
    public function execute(): ?ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('nebulapasskey/account_totp');
        $customerId = (int) $this->customerSession->getCustomerId();

        if (!$this->secretStorage->isConfirmed($customerId)) {
            // An enrolment that was never finished is not protecting anything, so abandoning it
            // needs no proof.
            $this->secretStorage->remove($customerId);
            $this->recoveryCodes->removeAll($customerId);

            return $redirect;
        }

        $outcome = $this->verificationService->verify(
            $customerId,
            (string) $this->getRequest()->getParam('code', '')
        );

        if (!$outcome->accepted) {
            $this->messageManager->addErrorMessage($outcome->message);

            return $redirect;
        }

        $this->secretStorage->remove($customerId);
        $this->recoveryCodes->removeAll($customerId);
        $this->totpSession->forget();

        $this->messageManager->addSuccessMessage(__('Two-step verification is off.'));

        return $redirect;
    }
}
