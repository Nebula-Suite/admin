<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

/**
 * Whether THIS browser session has passed the second factor.
 *
 * The one collaborator in the two-step path that genuinely differs between the storefront and the
 * admin. Everything else takes the account id as a parameter and has no opinion about who it
 * belongs to, which is why {@see TotpVerificationService} needs only this seam to serve both areas.
 *
 * WHY IT IS A SESSION PROPERTY AND NOT AN ACCOUNT ONE
 *
 * Verification is a property of a browser session rather than of an account: signing in on a phone
 * must not mark a laptop as verified. That is true of an administrator exactly as it is of a
 * customer, and it is the reason this is not simply a column next to the secret.
 *
 * WHAT EVERY IMPLEMENTATION OWES
 *
 * `isVerified()` must answer for the account that is signed in NOW, not merely "some verification
 * happened in this session". A session verified for one account and then reused for another, which
 * is what a login without a session regeneration produces, must not count as verified for the
 * second. Both implementations store the account id alongside the flag and compare it, rather than
 * storing a bare boolean.
 *
 * WHY THERE IS NO DI PREFERENCE FOR THIS
 *
 * Deliberately none, so that a class type-hinting this interface without an explicit binding fails
 * to construct rather than silently receiving the storefront implementation. A second factor that
 * quietly checks the wrong session is worse than one that does not start.
 */
interface TotpVerificationSessionInterface
{
    public function isVerified(): bool;

    public function markVerified(): void;

    public function forget(): void;
}
