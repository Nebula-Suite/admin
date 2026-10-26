<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Account\Totp;

use Magento\Customer\Controller\AccountInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Passkey\Model\Totp\TotpAuthenticator;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * Begin an enrolment: mint a secret and send the customer to the page that shows its QR code.
 *
 * POST rather than GET, because it writes. A GET that replaced a secret could be triggered by an
 * image tag on any page the customer visits, and the effect would be to silently invalidate the
 * authenticator they already have.
 */
class Setup extends Action implements AccountInterface, HttpPostActionInterface
{
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly TotpSecretStorage $secretStorage,
        private readonly TotpAuthenticator $authenticator
    ) {
        parent::__construct($context);
    }

    // Nullable: see the note in Totp/Index.php — the customer auth plugin returns null for guests.
    public function execute(): ?ResultInterface
    {
        $redirect = $this->resultRedirectFactory->create();
        $customerId = (int) $this->customerSession->getCustomerId();

        // Refuse to replace a WORKING second factor. Turning it off is a separate, deliberate act,
        // so that a stray request cannot quietly swap out the authenticator a customer relies on.
        if ($this->secretStorage->isConfirmed($customerId)) {
            $this->messageManager->addErrorMessage(
                __('Two-step verification is already on. Turn it off first if you want to set it up again.')
            );

            return $redirect->setPath('nebulapasskey/account_totp');
        }

        $this->secretStorage->startEnrolment($customerId, $this->authenticator->generateSecret());

        return $redirect->setPath('nebulapasskey/account_totp');
    }
}
