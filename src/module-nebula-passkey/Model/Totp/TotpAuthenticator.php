<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Totp;

use OTPHP\TOTP;

/**
 * Generating and checking time-based one-time codes.
 *
 * A thin seam over `spomky-labs/otphp` rather than a reimplementation. RFC 6238 is short enough to
 * write from scratch and that is exactly why people get it wrong: the mistakes are in the timing
 * window and the comparison, not in the HMAC.
 *
 * TWO THINGS THIS ADDS THAT THE LIBRARY DOES NOT
 *
 * A code is valid for a whole time step, and with leeway for the neighbouring ones too. That means
 * a code is replayable inside its own window: anyone who reads it over the shoulder, or off a
 * proxy log, has thirty to ninety seconds to use it themselves. `verify()` therefore returns WHICH
 * time step matched, and the caller records it, so the same step cannot be accepted twice.
 *
 * And the leeway is one step in each direction rather than the library default. That covers a
 * phone whose clock has drifted a little; widening it multiplies the number of codes valid at any
 * moment, which is a brute-force surface, and the codes are only six digits.
 */
class TotpAuthenticator
{
    public const PERIOD = 30;
    public const DIGITS = 6;
    public const ALGORITHM = 'sha1';

    /** RFC 4226 section 4: the shared secret MUST be at least 128 bits, and SHOULD be 160. */
    private const SECRET_BYTES = 20;

    /**
     * One step either side. Enough for ordinary clock drift, not enough to matter to an attacker.
     */
    private const LEEWAY_STEPS = 1;

    /**
     * Verify a code and say which time step it belonged to.
     *
     * @param string $secret Base32, decrypted.
     * @param int|null $afterTimestep The highest step already spent for this secret, or null if
     *                                none. A code from that step or earlier is refused even when it
     *                                is otherwise valid, which is what makes a code single use.
     * @param int|null $now Injectable so tests do not have to wait thirty seconds.
     * @return int|null The matched time step, or null if the code is not valid.
     */
    public function verify(
        string $secret,
        string $code,
        ?int $afterTimestep = null,
        ?int $now = null
    ): ?int {
        // Authenticator apps display codes in groups and people paste what they see. This is the
        // only normalisation done here: a length or shape check would be dead weight, because
        // otphp compares with hash_equals and therefore already refuses anything that is not
        // exactly the code, empty strings and letters included. A mutation run proved that, by
        // deleting such a check and failing nothing.
        $code = preg_replace('/\s+/', '', $code) ?? '';

        $now ??= time();
        $totp = $this->totp($secret);

        for ($offset = -self::LEEWAY_STEPS; $offset <= self::LEEWAY_STEPS; $offset++) {
            $timestamp = $now + ($offset * self::PERIOD);
            $timestep = intdiv($timestamp, self::PERIOD);

            if ($afterTimestep !== null && $timestep <= $afterTimestep) {
                // Already spent. Keep checking later steps rather than returning: a customer who
                // signs in twice inside one window should be told the code is used, not handed a
                // pass because an earlier offset happened to match first.
                continue;
            }

            // No leeway passed to the library: this loop is the window, so that it can report which
            // step matched. Letting the library widen it too would silently double the range.
            if ($totp->verify($code, $timestamp, 0)) {
                return $timestep;
            }
        }

        return null;
    }

    /**
     * 160 bits, which is what RFC 4226 specifies and what every authenticator app expects.
     *
     * The size is passed explicitly because otphp defaults to 64 BYTES, which is 104 base32
     * characters. Measured on the enrolment page: a secret that long wraps across the screen, is
     * hopeless to type when a camera will not focus, and is beyond what several authenticator apps
     * accept. Twenty bytes is the specified size and there is no security argument for more, since
     * the codes derived from it are six digits either way.
     */
    public function generateSecret(): string
    {
        return TOTP::generate(secretSize: self::SECRET_BYTES)->getSecret();
    }

    /**
     * The `otpauth://` URI an authenticator app scans or accepts pasted.
     *
     * The label is what the customer sees in their app's list, so it names the store and the
     * account rather than the module.
     */
    public function getProvisioningUri(string $secret, string $account, string $issuer): string
    {
        $totp = $this->totp($secret);
        $totp->setLabel($account);
        $totp->setIssuer($issuer);

        return $totp->getProvisioningUri();
    }

    private function totp(string $secret): TOTP
    {
        $totp = TOTP::createFromSecret($secret);
        $totp->setPeriod(self::PERIOD);
        $totp->setDigits(self::DIGITS);
        $totp->setDigest(self::ALGORITHM);

        return $totp;
    }
}
