<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Customer;

use Magento\Customer\Api\Data\CustomerInterface;

/**
 * Who signed in with a passkey, and how strongly.
 *
 * The verifier used to return the customer alone, which is everything needed to seat a session and
 * one fact short of everything needed to decide what that session may skip. Whether the
 * authenticator performed USER VERIFICATION is the difference between one factor and two, and the
 * caller needs it to decide whether this sign-in also answers the customer's second factor.
 *
 * The flag comes off the signed authenticator data, so it reports what the authenticator did rather
 * than what the ceremony asked for.
 */
final class CustomerAuthResult
{
    public function __construct(
        public readonly CustomerInterface $customer,
        public readonly bool $userVerified
    ) {
    }
}
