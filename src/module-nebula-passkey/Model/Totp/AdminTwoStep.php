<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

/**
 * The administrator's second factor, as one object the admin controllers can depend on.
 *
 * WHY A FACADE HERE WHEN THE STOREFRONT HAS NONE
 *
 * The storefront controllers take `TotpSecretStorage`, `RecoveryCodes` and `TotpSession`
 * separately, and that is fine there because the concrete types ARE the storefront ones. On the
 * admin every one of those has to be the virtual type instead, which would mean the same three
 * bindings repeated across five controllers in `di.xml`.
 *
 * Fifteen bindings is not merely verbose, it is fifteen chances to write the wrong one, and the
 * failure it produces is silent and bad: an admin controller bound to the customer storage would
 * start an enrolment on a CUSTOMER row keyed by the administrator's id, quietly corrupting a
 * different account's second factor. One binding, in one place, is a hazard that can be read in a
 * single screen and asserted by a single test.
 *
 * It is deliberately not subject-agnostic. There is one consumer shape today, the admin controllers,
 * and inventing a customer binding nothing uses would be a second thing to keep correct for no
 * reader's benefit. If the storefront controllers ever want the same shape, extract it then, from
 * two real callers rather than from one and a guess.
 *
 * WHAT IT DOES NOT DO
 *
 * It does not enforce. Nothing here asks an administrator for a code at sign-in; that is the gate,
 * and it lives in an observer so that it sees every way a session comes to exist rather than only
 * the login controller. Until that ships, enrolling is a thing an administrator can do and nothing
 * that happens to them.
 */
class AdminTwoStep
{
    public function __construct(
        private readonly TotpSecretStorage $secretStorage,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly TotpAuthenticator $authenticator,
        private readonly TotpVerificationSessionInterface $session
    ) {
    }

    /**
     * Whether this administrator has a second factor actually in force.
     */
    public function isOn(int $adminUserId): bool
    {
        return $this->secretStorage->isConfirmed($adminUserId);
    }

    /**
     * Whether they have a secret they have not yet proved they can produce a code from.
     */
    public function isEnrolling(int $adminUserId): bool
    {
        return $this->secretStorage->hasEnrolmentInProgress($adminUserId);
    }

    /**
     * Mint a secret and put the enrolment in progress, replacing an abandoned one.
     *
     * Refuses to replace a CONFIRMED secret. Turning the factor off is a separate, deliberate act,
     * so that no single request can quietly swap out the authenticator somebody relies on.
     *
     * @return bool false when a working second factor is already in place
     */
    public function beginEnrolment(int $adminUserId): bool
    {
        if ($this->isOn($adminUserId)) {
            return false;
        }

        $this->secretStorage->startEnrolment($adminUserId, $this->authenticator->generateSecret());

        return true;
    }

    /**
     * The `otpauth://` URI for the enrolment in progress, or null when there is none.
     *
     * @param string $account the label shown in the authenticator app's list
     * @param string $issuer  the name shown beside it
     */
    public function provisioningUri(int $adminUserId, string $account, string $issuer): ?string
    {
        if (!$this->isEnrolling($adminUserId)) {
            return null;
        }

        $secret = $this->secretStorage->getSecret($adminUserId);

        return $secret === null ? null : $this->authenticator->getProvisioningUri($secret, $account, $issuer);
    }

    /**
     * The secret itself, for somebody typing it in rather than scanning it.
     *
     * Not an extra exposure: the QR code beside it encodes exactly this string, so anything that
     * can read the page can already read the secret. What it adds is the enrolment path for a
     * person with no camera, a desktop authenticator, or a phone that will not focus, and the
     * storefront page has offered it since TOTP shipped.
     *
     * Null unless an enrolment is in progress, for the reason the provisioning URI is: handing back
     * a CONFIRMED secret would be a second copy of a working factor's key, printed on a page
     * reload.
     */
    public function enrolmentSecret(int $adminUserId): ?string
    {
        return $this->isEnrolling($adminUserId) ? $this->secretStorage->getSecret($adminUserId) : null;
    }

    /**
     * Accept a code as proof the enrolment worked, and turn the factor on.
     *
     * Confirming on the GENERATED secret rather than on a code produced from it is how people end
     * up locked out by a QR code they never actually scanned, so the proof is the whole step.
     *
     * @return string[]|null the fresh recovery codes, in clear and shown once, or null if refused
     */
    public function confirmEnrolment(int $adminUserId, string $code): ?array
    {
        $secret = $this->secretStorage->getSecret($adminUserId);
        if ($secret === null || !$this->isEnrolling($adminUserId)) {
            return null;
        }

        $timestep = $this->authenticator->verify($secret, $code);
        if ($timestep === null) {
            return null;
        }

        // The confirming code is spent as it is accepted, so it cannot also answer a challenge
        // inside the same window.
        $this->secretStorage->confirm($adminUserId, $timestep);

        // Codes are issued at the moment the factor becomes real. Issuing them during an enrolment
        // that is then abandoned would leave somebody holding recovery codes for a factor they do
        // not have.
        $codes = $this->recoveryCodes->regenerate($adminUserId);

        // This session just proved the factor, so it must not immediately be challenged for it.
        $this->session->markVerified();

        return $codes;
    }

    /**
     * Turn it off, taking the recovery codes with it.
     *
     * Both, always. A secret removed while its recovery codes survived would leave rows that still
     * unlock an account whose owner believes the factor is gone.
     */
    public function disable(int $adminUserId): void
    {
        $this->secretStorage->remove($adminUserId);
        $this->recoveryCodes->removeAll($adminUserId);
        $this->session->forget();
    }

    /**
     * A fresh batch, discarding the previous one.
     *
     * @return string[] in clear, to be shown once
     */
    public function regenerateRecoveryCodes(int $adminUserId): array
    {
        return $this->recoveryCodes->regenerate($adminUserId);
    }

    public function remainingRecoveryCodes(int $adminUserId): int
    {
        return $this->recoveryCodes->countRemaining($adminUserId);
    }
}
