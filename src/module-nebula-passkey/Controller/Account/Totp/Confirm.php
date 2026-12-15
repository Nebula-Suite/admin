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
use Nebula\Passkey\Model\Totp\TotpAuthenticator;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\Totp\TotpSession;

/**
 * Finish an enrolment by proving the authenticator works.
 *
 * The proof is the whole point of this step. Marking a secret active because it was GENERATED, as
 * against because the customer produced a code from it, is how people end up locked out by a QR
 * code they never actually scanned.
 */
class Confirm extends Action implements AccountInterface, HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly TotpSecretStorage $secretStorage,
        private readonly TotpAuthenticator $authenticator,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly TotpSession $totpSession
    ) {
        parent::__construct($context);
    }

    // Nullable: see the note in Totp/Index.php — the customer auth plugin returns null for guests.
    public function execute(): ?ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('nebulapasskey/account_totp');
        $customerId = (int) $this->customerSession->getCustomerId();

        $secret = $this->secretStorage->getSecret($customerId);
        if ($secret === null || !$this->secretStorage->hasEnrolmentInProgress($customerId)) {
            $this->messageManager->addErrorMessage(__('Start setting up two-step verification first.'));

            return $redirect;
        }

        $timestep = $this->authenticator->verify($secret, (string) $this->getRequest()->getParam('code', ''));
        if ($timestep === null) {
            $this->messageManager->addErrorMessage(
                __('That code was not correct. Check your authenticator app and try again.')
            );

            return $redirect;
        }

        // The confirming code is spent as it is accepted, so it cannot also be used to sign in
        // during the same window.
        $this->secretStorage->confirm($customerId, $timestep);

        // Codes are issued at the moment the factor becomes real, not before. Issuing them during
        // an enrolment that is then abandoned would leave a customer holding recovery codes for a
        // second factor they do not have.
        $codes = $this->recoveryCodes->regenerate($customerId);
        $this->customerSession->setData('nebula_passkey_fresh_recovery_codes', $codes);

        // This session just proved the factor, so it should not immediately be challenged for it.
        $this->totpSession->markVerified();

        $this->messageManager->addSuccessMessage(__('Two-step verification is on.'));

        return $redirect;
    }
}
