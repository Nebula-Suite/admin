<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Customer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * The card that asks a customer to add a second factor, shown across the
 * account area until they have one.
 *
 * It is here rather than in the mail that brings them in. A customer reading
 * that mail has not signed in yet and still holds a password somebody else
 * chose; the first thing to do is replace it, and a second call to action in
 * the same message competes with that. Inside the account they are already
 * signed in and one click away from acting.
 *
 * It disappears the moment either factor exists. A card that keeps asking after
 * the customer has complied is how people learn to stop reading cards.
 */
class SecurityPrompt extends Template
{
    /**
     * Pages where the card would be telling somebody to do what they are
     * already doing.
     *
     * @var array<int, string>
     */
    private const SILENT_ON = [
        'nebulapasskey_account_passkey_index',
        'nebulapasskey_account_totp_index',
        'nebulapasskey_totp_challenge',
    ];

    /**
     * @param \Magento\Framework\View\Element\Template\Context $context
     * @param \Magento\Customer\Model\Session $customerSession
     * @param \Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface $credentials
     * @param \Nebula\Passkey\Model\Totp\TotpSecretStorage $secretStorage
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly CustomerSession $customerSession,
        private readonly CustomerCredentialRepositoryInterface $credentials,
        private readonly TotpSecretStorage $secretStorage,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return bool
     */
    public function shouldRender(): bool
    {
        if (in_array($this->getRequest()->getFullActionName(), self::SILENT_ON, true)) {
            return false;
        }

        $customerId = (int) $this->customerSession->getCustomerId();

        if ($customerId <= 0) {
            return false;
        }

        return $this->credentials->countByCustomerId($customerId) === 0
            && !$this->secretStorage->isConfirmed($customerId);
    }

    /**
     * @return string
     */
    public function getPasskeyUrl(): string
    {
        return $this->getUrl('passkey/account_passkey');
    }

    /**
     * @return string
     */
    public function getTwoStepUrl(): string
    {
        return $this->getUrl('passkey/account_totp');
    }
}
