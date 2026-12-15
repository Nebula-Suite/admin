<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

use OTPHP\Factory;
use OTPHP\TOTP;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Totp\TotpAuthenticator;

/**
 * The timing window, which is where TOTP is actually got wrong.
 *
 * The HMAC is a library's problem and it does not get that wrong. What implementations get wrong is
 * everything around it: how wide the acceptance window is, whether a code can be used twice inside
 * that window, and whether a malformed submission reaches the comparison at all.
 *
 * Time is injected throughout. A test that waited for real clock steps would take minutes and would
 * be flaky at the boundaries, which is precisely where the interesting behaviour is.
 */
class TotpAuthenticatorTest extends TestCase
{
    /** A fixed instant, and one deliberately not aligned to a step boundary. */
    private const NOW = 1_800_000_017;

    private TotpAuthenticator $authenticator;
    private string $secret;

    protected function setUp(): void
    {
        $this->authenticator = new TotpAuthenticator();
        $this->secret = $this->authenticator->generateSecret();
    }

    /**
     * The control. Without it, an authenticator that rejected everything would satisfy every
     * refusal below while making two-factor sign-in impossible.
     */
    public function testAcceptsTheCurrentCode(): void
    {
        $step = intdiv(self::NOW, TotpAuthenticator::PERIOD);

        $this->assertSame(
            $step,
            $this->authenticator->verify($this->secret, $this->codeAt(self::NOW), null, self::NOW)
        );
    }

    public function testRejectsAWrongCode(): void
    {
        $wrong = str_pad((string) ((int) $this->codeAt(self::NOW) + 1 % 1000000), 6, '0', STR_PAD_LEFT);

        $this->assertNull($this->authenticator->verify($this->secret, $wrong, null, self::NOW));
    }

    /**
     * One step of drift in each direction is tolerated, because phone clocks drift and the
     * alternative is a support ticket rather than a security improvement.
     */
    public function testAcceptsOneStepOfClockDriftInEitherDirection(): void
    {
        $period = TotpAuthenticator::PERIOD;

        $this->assertNotNull(
            $this->authenticator->verify($this->secret, $this->codeAt(self::NOW - $period), null, self::NOW),
            'a phone running one step slow should still work'
        );
        $this->assertNotNull(
            $this->authenticator->verify($this->secret, $this->codeAt(self::NOW + $period), null, self::NOW),
            'a phone running one step fast should still work'
        );
    }

    /**
     * And no more than one. Every extra step of leeway is another six-digit code valid right now,
     * which is a brute-force surface rather than a convenience.
     */
    public function testRejectsTwoStepsOfDrift(): void
    {
        $period = TotpAuthenticator::PERIOD;

        $this->assertNull(
            $this->authenticator->verify($this->secret, $this->codeAt(self::NOW - 2 * $period), null, self::NOW)
        );
        $this->assertNull(
            $this->authenticator->verify($this->secret, $this->codeAt(self::NOW + 2 * $period), null, self::NOW)
        );
    }

    /**
     * The replay case, and the reason verify() reports a time step instead of a boolean.
     *
     * A code is valid for its whole window, so without this it can be used twice: once by the
     * customer and once by whoever read it over their shoulder or out of a proxy log, any time in
     * the next thirty seconds.
     */
    public function testRefusesACodeFromATimeStepAlreadySpent(): void
    {
        $code = $this->codeAt(self::NOW);

        $step = $this->authenticator->verify($this->secret, $code, null, self::NOW);
        $this->assertNotNull($step, 'precondition: the code is valid the first time');

        $this->assertNull(
            $this->authenticator->verify($this->secret, $code, $step, self::NOW),
            'the same code inside the same window must not be accepted twice'
        );
    }

    /**
     * Spending a step must not invalidate the ones after it. Otherwise a customer who signs in
     * cannot sign in again for the rest of the day.
     */
    public function testACodeFromALaterStepStillWorksAfterAnEarlierOneWasSpent(): void
    {
        $period = TotpAuthenticator::PERIOD;
        $spent = intdiv(self::NOW, $period);
        $later = self::NOW + $period;

        $this->assertNotNull(
            $this->authenticator->verify($this->secret, $this->codeAt($later), $spent, $later)
        );
    }

    /**
     * The drift tolerance must not become a replay hole. A code from the PREVIOUS step is normally
     * accepted, but not once that step has been spent.
     */
    public function testTheDriftWindowDoesNotResurrectASpentStep(): void
    {
        $period = TotpAuthenticator::PERIOD;
        $previousStep = intdiv(self::NOW - $period, $period);

        $this->assertNull(
            $this->authenticator->verify(
                $this->secret,
                $this->codeAt(self::NOW - $period),
                $previousStep,
                self::NOW
            )
        );
    }

    /**
     * A contract test rather than a test of a branch. Nothing in this class checks the shape of a
     * submission: otphp compares with hash_equals, so anything that is not exactly the code is
     * already refused. A mutation run is what established that, by deleting an explicit check here
     * and failing nothing, after which the check was removed rather than kept as decoration.
     *
     * The assertions stay, because the behaviour is the requirement whoever implements it.
     */
    public function testRejectsAnythingThatIsNotSixDigits(): void
    {
        foreach (['', '12345', '1234567', 'abcdef', '12345a', '  ', '-12345'] as $malformed) {
            $this->assertNull(
                $this->authenticator->verify($this->secret, $malformed, null, self::NOW),
                sprintf('"%s" should not be accepted as a code', $malformed)
            );
        }
    }

    /**
     * Authenticator apps display codes in groups, and people paste what they see. Stripping
     * whitespace is a usability decision that must not widen what counts as valid.
     */
    public function testIgnoresWhitespaceInAPastedCode(): void
    {
        $code = $this->codeAt(self::NOW);
        $spaced = substr($code, 0, 3) . ' ' . substr($code, 3);

        $this->assertNotNull($this->authenticator->verify($this->secret, $spaced, null, self::NOW));
    }

    /**
     * Two customers must not share a secret, and a secret must be long enough to be worth having.
     * RFC 4226 asks for 160 bits, which is 32 base32 characters.
     */
    public function testGeneratesADistinctSecretOfTheExpectedStrength(): void
    {
        $first = $this->authenticator->generateSecret();
        $second = $this->authenticator->generateSecret();

        $this->assertNotSame($first, $second);
        $this->assertGreaterThanOrEqual(32, strlen($first));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]+$/', $first, 'not valid base32');
    }

    /**
     * The provisioning URI is what the customer's app stores, and its label is what they see in a
     * list beside their other accounts.
     */
    public function testTheProvisioningUriNamesTheStoreAndTheAccount(): void
    {
        $uri = $this->authenticator->getProvisioningUri(
            $this->secret,
            'shopper@example.com',
            'Example Store'
        );

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString(rawurlencode('shopper@example.com'), $uri);
        $this->assertStringContainsString('issuer=' . rawurlencode('Example Store'), $uri);
    }

    /**
     * The round trip, which is the assertion that actually matters: an authenticator app rebuilds a
     * generator from this URI, and the codes it then shows have to be codes we accept.
     *
     * Written after a weaker version failed for the wrong reason. It asserted the URI carried
     * `period=30` and `digits=6`; otphp omits both, correctly, because they are the otpauth
     * defaults every app already assumes. Asserting the text would have made a correct URI look
     * broken while saying nothing about whether the two sides agree. Reconstructing the generator
     * says exactly that, and it keeps saying it if PERIOD or DIGITS ever change, because then the
     * URI would have to start carrying them.
     */
    public function testAnAuthenticatorAppRebuiltFromTheUriProducesCodesWeAccept(): void
    {
        $uri = $this->authenticator->getProvisioningUri(
            $this->secret,
            'shopper@example.com',
            'Example Store'
        );

        $app = Factory::loadFromProvisioningUri($uri);

        $this->assertNotNull(
            $this->authenticator->verify($this->secret, $app->at(self::NOW), null, self::NOW),
            'The code the customer would read off their app is not one we accept.'
        );
    }

    /**
     * The parameters have to be the otpauth defaults.
     *
     * `getProvisioningUri()` omits period, digits and algorithm when they match the defaults, which
     * is correct and is what keeps the URI short. The consequence is that an authenticator app
     * which ignores those parameters still produces the right codes ONLY while we use the defaults.
     * Changing PERIOD to 60 would still round-trip through the URI, and would still break every app
     * that does not read it back, which is why the round-trip test alone does not cover this.
     */
    public function testTheParametersAreTheOnesEveryAuthenticatorAppAssumes(): void
    {
        $this->assertSame(30, TotpAuthenticator::PERIOD);
        $this->assertSame(6, TotpAuthenticator::DIGITS);
        $this->assertSame('sha1', TotpAuthenticator::ALGORITHM);
    }

    /** The code an authenticator app would show at a given instant. */
    private function codeAt(int $timestamp): string
    {
        $totp = TOTP::createFromSecret($this->secret);
        $totp->setPeriod(TotpAuthenticator::PERIOD);
        $totp->setDigits(TotpAuthenticator::DIGITS);
        $totp->setDigest(TotpAuthenticator::ALGORITHM);

        return $totp->at($timestamp);
    }
}
