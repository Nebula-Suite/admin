<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Customer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Passkey\Model\Totp\QrCodeRenderer;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpAuthenticator;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * The customer's two-step verification page.
 *
 * Never cached: it renders a secret during enrolment and recovery codes immediately after one.
 */
class TwoStep extends Template
{
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly TotpSecretStorage $secretStorage,
        private readonly TotpAuthenticator $authenticator,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly QrCodeRenderer $qrCodeRenderer,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getCacheLifetime(): ?int
    {
        return null;
    }

    public function isEnabled(): bool
    {
        return $this->secretStorage->isConfirmed($this->customerId());
    }

    public function hasEnrolmentInProgress(): bool
    {
        return $this->secretStorage->hasEnrolmentInProgress($this->customerId());
    }

    public function getRecoveryCodesRemaining(): int
    {
        return $this->recoveryCodes->countRemaining($this->customerId());
    }

    /**
     * Codes to show ONCE, handed over by the controller that generated them.
     *
     * Read and cleared in the same call, so a refresh does not show them again and the browser's
     * back button cannot resurrect them from the session.
     *
     * @return string[]
     */
    public function consumeFreshRecoveryCodes(): array
    {
        $codes = $this->customerSession->getData('nebula_passkey_fresh_recovery_codes');
        $this->customerSession->unsetData('nebula_passkey_fresh_recovery_codes');

        return is_array($codes) ? $codes : [];
    }

    /**
     * The QR code for an enrolment in progress, as an inline data URI.
     */
    public function getQrCodeDataUri(): ?string
    {
        $uri = $this->getProvisioningUri();

        return $uri === null ? null : $this->qrCodeRenderer->asDataUri($uri);
    }

    /**
     * The secret in the form a customer types when their camera will not cooperate.
     *
     * Shown in groups of four, which is how every authenticator app presents it.
     */
    public function getManualEntrySecret(): ?string
    {
        $secret = $this->enrolmentSecret();

        return $secret === null ? null : trim(chunk_split($secret, 4, ' '));
    }

    private function getProvisioningUri(): ?string
    {
        $secret = $this->enrolmentSecret();
        if ($secret === null) {
            return null;
        }

        return $this->authenticator->getProvisioningUri(
            $secret,
            (string) $this->customerSession->getCustomer()->getEmail(),
            (string) $this->_storeManager->getStore()->getName()
        );
    }

    /**
     * Only ever returns a secret for an enrolment that is still in progress.
     *
     * A confirmed secret is never rendered again. Showing it on a page the customer can revisit
     * would put a working credential on screen long after the one moment it needed to be there.
     */
    private function enrolmentSecret(): ?string
    {
        if (!$this->secretStorage->hasEnrolmentInProgress($this->customerId())) {
            return null;
        }

        return $this->secretStorage->getSecret($this->customerId());
    }

    private function customerId(): int
    {
        return (int) $this->customerSession->getCustomerId();
    }

    public function getFormKey(): string
    {
        return (string) $this->getData('form_key');
    }

    public function url(string $route): string
    {
        return $this->getUrl($route);
    }
}
