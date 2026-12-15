<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use Magento\Customer\Model\Session as CustomerSession;

/**
 * Whether THIS session has passed the second factor.
 *
 * Kept on the customer session rather than in the database, because it is a property of a browser
 * session and not of an account: signing in on a phone must not mark a laptop as verified.
 *
 * The storefront implementation of {@see TotpVerificationSessionInterface}; the admin one is
 * {@see AdminTotpSession}.
 *
 * The flag is cleared whenever the session identity changes. Magento regenerates the session id on
 * login and on logout, and a verified flag that survived either would carry across the boundary it
 * exists to protect.
 */
class TotpSession implements TotpVerificationSessionInterface
{
    private const KEY = 'nebula_passkey_totp_verified_customer';

    public function __construct(
        private readonly CustomerSession $customerSession
    ) {
    }

    /**
     * Verified, and verified AS THIS CUSTOMER.
     *
     * The customer id is stored alongside the flag rather than a bare boolean. A session that was
     * verified for one customer and then reused for another, which is what a login without a
     * session regeneration produces, must not count as verified for the second.
     */
    public function isVerified(): bool
    {
        $verifiedFor = $this->customerSession->getData(self::KEY);

        return $verifiedFor !== null
            && (int) $verifiedFor === (int) $this->customerSession->getCustomerId();
    }

    public function markVerified(): void
    {
        $this->customerSession->setData(self::KEY, (int) $this->customerSession->getCustomerId());
    }

    public function forget(): void
    {
        $this->customerSession->unsetData(self::KEY);
    }
}
