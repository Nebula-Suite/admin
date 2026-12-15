<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Enrolment;

use Magento\Customer\Model\Session as CustomerSession;

/**
 * Whether the signed-in customer postponed enrolment for this session.
 *
 * Keyed to the customer id, so a session that changes hands (login as another account in the same
 * browser) does not carry somebody else's postponement.
 */
class EnrolmentSession
{
    private const KEY = 'nebula_passkey_enrolment_deferred_customer';

    /**
     * @param \Magento\Customer\Model\Session $customerSession
     */
    public function __construct(
        private readonly CustomerSession $customerSession
    ) {
    }

    /**
     * @return bool
     */
    public function isDeferred(): bool
    {
        $deferredFor = $this->customerSession->getData(self::KEY);

        return $deferredFor !== null
            && (int) $deferredFor === (int) $this->customerSession->getCustomerId();
    }

    /**
     * @return void
     */
    public function defer(): void
    {
        $this->customerSession->setData(self::KEY, (int) $this->customerSession->getCustomerId());
    }
}
