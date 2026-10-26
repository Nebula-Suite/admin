<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Totp\AdminTwoStep;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpAuthenticator;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\Totp\TotpVerificationSessionInterface;

/**
 * The rules an administrator's second factor follows, as opposed to where it is stored.
 *
 * The storage classes are tested against fakes that honour the query. This is the layer above: the
 * decisions that are not obvious from any one of them, and that would each be a way to lock
 * somebody out of an admin nobody else can let them back into.
 */
class AdminTwoStepTest extends TestCase
{
    private const ADMIN = 7;
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /**
     * The control: with nothing in place, starting an enrolment is allowed and mints a secret.
     * Without this every refusal below could be satisfied by a class that refused everything.
     */
    public function testAnEnrolmentCanBeStartedWhenThereIsNoSecondFactor(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $storage->method('isConfirmed')->willReturn(false);
        $storage->expects($this->once())->method('startEnrolment')->with(self::ADMIN, self::SECRET);

        $authenticator = $this->createStub(TotpAuthenticator::class);
        $authenticator->method('generateSecret')->willReturn(self::SECRET);

        $this->assertTrue(
            $this->twoStep(storage: $storage, authenticator: $authenticator)->beginEnrolment(self::ADMIN)
        );
    }

    /**
     * A working second factor is never replaced by starting a new enrolment.
     *
     * Turning it off has to be a separate, deliberate act. Otherwise one request, from a stray link
     * or a double-submitted form, silently swaps out the authenticator somebody relies on and they
     * find out at their next sign-in, which is exactly when they cannot fix it.
     */
    public function testStartingAnEnrolmentCannotReplaceAWorkingSecondFactor(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $storage->method('isConfirmed')->willReturn(true);
        $storage->expects($this->never())->method('startEnrolment');

        $this->assertFalse($this->twoStep(storage: $storage)->beginEnrolment(self::ADMIN));
    }

    /**
     * A wrong code confirms nothing, issues nothing and verifies nothing.
     *
     * All three, because each is a separate way for the refusal to be incomplete. Issuing recovery
     * codes on a failed confirmation would hand somebody a set that unlocks a factor they never
     * turned on; marking the session verified would waive a challenge that was never answered.
     */
    public function testAWrongCodeConfirmsNothing(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $storage->method('getSecret')->willReturn(self::SECRET);
        $storage->method('hasEnrolmentInProgress')->willReturn(true);
        $storage->expects($this->never())->method('confirm');

        $authenticator = $this->createStub(TotpAuthenticator::class);
        $authenticator->method('verify')->willReturn(null);

        $codes = $this->createMock(RecoveryCodes::class);
        $codes->expects($this->never())->method('regenerate');

        $session = $this->createMock(TotpVerificationSessionInterface::class);
        $session->expects($this->never())->method('markVerified');

        $result = $this->twoStep($storage, $codes, $authenticator, $session)
            ->confirmEnrolment(self::ADMIN, '000000');

        $this->assertNull($result);
    }

    /**
     * A right code confirms, spending the time step that produced it.
     *
     * The step matters: without it the confirming code stays valid for the rest of its window and
     * could also answer a challenge, which is one code used twice.
     */
    public function testARightCodeConfirmsAndSpendsItsTimeStep(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $storage->method('getSecret')->willReturn(self::SECRET);
        $storage->method('hasEnrolmentInProgress')->willReturn(true);
        $storage->expects($this->once())->method('confirm')->with(self::ADMIN, 12345);

        $authenticator = $this->createStub(TotpAuthenticator::class);
        $authenticator->method('verify')->willReturn(12345);

        $codes = $this->createStub(RecoveryCodes::class);
        $codes->method('regenerate')->willReturn(['aaaaa-bbbbb']);

        $session = $this->createMock(TotpVerificationSessionInterface::class);
        $session->expects($this->once())->method('markVerified');

        $result = $this->twoStep($storage, $codes, $authenticator, $session)
            ->confirmEnrolment(self::ADMIN, '123456');

        $this->assertSame(['aaaaa-bbbbb'], $result);
    }

    /**
     * Confirming is refused when no enrolment is in progress, even with a code that verifies.
     *
     * Otherwise a valid code against an ALREADY CONFIRMED secret would re-issue recovery codes,
     * silently invalidating the set the administrator is holding.
     */
    public function testConfirmingWithNoEnrolmentInProgressIsRefused(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $storage->method('getSecret')->willReturn(self::SECRET);
        $storage->method('hasEnrolmentInProgress')->willReturn(false);
        $storage->expects($this->never())->method('confirm');

        $authenticator = $this->createStub(TotpAuthenticator::class);
        $authenticator->method('verify')->willReturn(12345);

        $codes = $this->createMock(RecoveryCodes::class);
        $codes->expects($this->never())->method('regenerate');

        $result = $this->twoStep($storage, $codes, $authenticator)
            ->confirmEnrolment(self::ADMIN, '123456');

        $this->assertNull($result);
    }

    /**
     * Turning it off removes the recovery codes as well as the secret.
     *
     * This is the assertion most worth having in the file. A secret removed while its codes
     * survived leaves rows that still unlock an account whose owner has been told the factor is
     * gone, and nothing in the interface would show it: the page reads "off" either way.
     */
    public function testTurningItOffRemovesTheRecoveryCodesToo(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $storage->expects($this->once())->method('remove')->with(self::ADMIN);

        $codes = $this->createMock(RecoveryCodes::class);
        $codes->expects($this->once())->method('removeAll')->with(self::ADMIN);

        $session = $this->createMock(TotpVerificationSessionInterface::class);
        $session->expects($this->once())->method('forget');

        $this->twoStep($storage, $codes, session: $session)->disable(self::ADMIN);
    }

    /**
     * There is no QR code to show when there is no enrolment to show one for.
     *
     * A provisioning URI built from a CONFIRMED secret would be a working QR code for a factor that
     * is already on, which is a second copy of the secret handed out on a page reload.
     *
     * THE SECRET IS PRESENT ON PURPOSE. The first version of this case left `getSecret()` at the
     * stub's default null, so removing the enrolment guard still produced no URI and the mutation
     * survived: the test was resting on a null secret rather than on the guard. With a real secret
     * there, the guard is the only thing that can refuse.
     */
    public function testThereIsNoProvisioningUriWhenNotEnrolling(): void
    {
        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('hasEnrolmentInProgress')->willReturn(false);
        $storage->method('getSecret')->willReturn(self::SECRET);

        $authenticator = $this->createMock(TotpAuthenticator::class);
        $authenticator->expects($this->never())->method('getProvisioningUri');

        $this->assertNull(
            $this->twoStep(storage: $storage, authenticator: $authenticator)
                ->provisioningUri(self::ADMIN, 'alice', 'Nebula Admin')
        );
    }

    public function testTheProvisioningUriNamesTheAccountAndTheIssuer(): void
    {
        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('hasEnrolmentInProgress')->willReturn(true);
        $storage->method('getSecret')->willReturn(self::SECRET);

        $authenticator = $this->createMock(TotpAuthenticator::class);
        $authenticator->expects($this->once())
            ->method('getProvisioningUri')
            ->with(self::SECRET, 'alice', 'Nebula Admin')
            ->willReturn('otpauth://totp/x');

        $this->assertSame(
            'otpauth://totp/x',
            $this->twoStep(storage: $storage, authenticator: $authenticator)
                ->provisioningUri(self::ADMIN, 'alice', 'Nebula Admin')
        );
    }

    private function twoStep(
        ?TotpSecretStorage $storage = null,
        ?RecoveryCodes $codes = null,
        ?TotpAuthenticator $authenticator = null,
        ?TotpVerificationSessionInterface $session = null
    ): AdminTwoStep {
        return new AdminTwoStep(
            $storage ?? $this->createStub(TotpSecretStorage::class),
            $codes ?? $this->createStub(RecoveryCodes::class),
            $authenticator ?? $this->createStub(TotpAuthenticator::class),
            $session ?? $this->createStub(TotpVerificationSessionInterface::class)
        );
    }
}
