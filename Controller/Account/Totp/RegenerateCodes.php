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
use Nebula\Passkey\Model\Totp\TotpVerificationService;

/**
 * Issue a fresh set of recovery codes and discard the old ones.
 *
 * Guarded the same way as turning the factor off, and for the same reason: a set of recovery codes
 * IS the second factor, in a form that never expires. Handing out a new set to whoever is sitting
 * at the browser would be handing out permanent access.
 */
class RegenerateCodes extends Action implements AccountInterface, HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly TotpSecretStorage $secretStorage,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly TotpVerificationService $verificationService
    ) {
        parent::__construct($context);
    }

    // Nullable: see the note in Totp/Index.php — the customer auth plugin returns null for guests.
    public function execute(): ?ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create()->setPath('nebulapasskey/account_totp');
        $customerId = (int) $this->customerSession->getCustomerId();

        if (!$this->secretStorage->isConfirmed($customerId)) {
            $this->messageManager->addErrorMessage(__('Turn on two-step verification first.'));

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

        $codes = $this->recoveryCodes->regenerate($customerId);
        $this->customerSession->setData('nebula_passkey_fresh_recovery_codes', $codes);

        $this->messageManager->addSuccessMessage(
            __('New recovery codes. Your previous codes no longer work.')
        );

        return $redirect;
    }
}
