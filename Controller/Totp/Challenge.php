<?php

declare(strict_types=1);

namespace Nebula\Passkey\Controller\Totp;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\Totp\TotpSession;

/**
 * "Enter the code from your authenticator app."
 *
 * Deliberately NOT behind Magento\Customer\Controller\AccountInterface. That marker redirects a
 * request without a customer session to the login page, and this page is reached by a session that
 * HAS one; the redirect would be a loop. Its own guard is below, and it is the mirror image: it
 * refuses anyone who is not mid-verification.
 */
class Challenge extends Action implements HttpGetActionInterface
{
    public function __construct(
        Context $context,
        private readonly PageFactory $pageFactory,
        private readonly CustomerSession $customerSession,
        private readonly TotpSecretStorage $secretStorage,
        private readonly TotpSession $totpSession
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        if (!$this->customerSession->isLoggedIn()) {
            return $this->resultRedirectFactory->create()->setPath('customer/account/login');
        }

        // Nothing outstanding: either they have no second factor, or they have already used it.
        // Rendering the form anyway would invite a code that could then be spent for nothing.
        if (
            $this->totpSession->isVerified()
            || !$this->secretStorage->isConfirmed((int) $this->customerSession->getCustomerId())
        ) {
            return $this->resultRedirectFactory->create()->setPath('customer/account');
        }

        $page = $this->pageFactory->create();
        $page->getConfig()->getTitle()->set((string) __('Two-step verification'));

        return $page;
    }
}
