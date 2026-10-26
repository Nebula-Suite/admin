<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Ceremony;

use Webauthn\CredentialRecord;

/**
 * The outcome of a verified assertion.
 *
 * `verify()` used to return the updated CredentialRecord alone, which is everything needed to
 * persist the new signature counter and nothing else. One more fact turns out to matter: whether
 * the authenticator actually performed USER VERIFICATION for this assertion, meaning it asked for a
 * biometric, a PIN or a screen unlock rather than only confirming that somebody was present.
 *
 * That distinction is the difference between one factor and two. A passkey asserted with user
 * verification is possession of the authenticator PLUS something the person is or knows, which is
 * what every definition of multi-factor asks for; the same passkey asserted with presence only is
 * possession alone.
 *
 * The flag comes off the signed authenticator data, so it reports what the authenticator did rather
 * than what the server asked for. Options are generated with `userVerification: preferred`, which
 * an authenticator is free to ignore, and reading the request instead of the response would let a
 * device that skipped the check be treated as though it had not.
 */
final class AssertionResult
{
    public function __construct(
        public readonly CredentialRecord $record,
        public readonly bool $userVerified
    ) {
    }
}
