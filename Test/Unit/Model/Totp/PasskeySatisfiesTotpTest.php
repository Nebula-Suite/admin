<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Totp;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Totp\PasskeySatisfiesTotp;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\Totp\TotpSession;
use Nebula\Passkey\Model\TwoFactor\AdminTwoFactorBridge;

/**
 * When a customer's passkey sign-in also answers their second factor.
 *
 * The same argument as the admin side: a passkey asserted WITH user verification is possession of
 * the authenticator plus a biometric, a PIN or a screen unlock, which is two factors, and a code on
 * top is what makes people turn both off. The same conditions, too, and one that only applies here.
 *
 * The oracle is whether the session was marked verified, which is the mechanism. A test that drove
 * a sign-in and looked at where the browser ended up would observe the symptom and would pass on an
 * install where no customer had a second factor at all.
 */
class PasskeySatisfiesTotpTest extends TestCase
{
    private const CUSTOMER = 42;

    /**
     * The binding under test. Overridden by {@see AdminPasskeySatisfiesTotpTest}, which re-runs
     * every case here against the admin's flag and scope: the conditions are properties of what a
     * passkey is, not of who is holding one, so both subjects owe the same answers.
     */
    protected function configPath(): string
    {
        return PasskeySatisfiesTotp::XML_PATH_SATISFIES_2FA;
    }

    protected function configScope(): string
    {
        return 'store';
    }


    private bool $marked = false;

    /**
     * The control. Everything true, and the second factor is answered; without it, a class that
     * answered nothing would satisfy every refusal below.
     */
    public function testGrantsWhenTheAssertionWasUserVerified(): void
    {
        $granted = $this->subject(enrolled: true, settingOn: true)
            ->grantIfPasskeyCountsAsTwoFactors(self::CUSTOMER, true);

        $this->assertTrue($granted);
        $this->assertTrue($this->marked, 'the session was never actually marked verified');
    }

    /**
     * The security-critical case. An assertion that only proved somebody was present is possession
     * alone: one factor. Waiving the second for it turns two-step verification into one step.
     */
    public function testGrantsNothingWhenTheAuthenticatorOnlyProvedPresence(): void
    {
        $granted = $this->subject(enrolled: true, settingOn: true)
            ->grantIfPasskeyCountsAsTwoFactors(self::CUSTOMER, false);

        $this->assertFalse($granted);
        $this->assertFalse($this->marked);
    }

    /**
     * A customer with no second factor has nothing to waive, and saying so honestly matters: a true
     * answer would tell the caller a factor had been satisfied when none was ever asked for.
     */
    public function testGrantsNothingWhenTheCustomerHasNoSecondFactor(): void
    {
        $granted = $this->subject(enrolled: false, settingOn: true)
            ->grantIfPasskeyCountsAsTwoFactors(self::CUSTOMER, true);

        $this->assertFalse($granted);
        $this->assertFalse($this->marked);
    }

    public function testGrantsNothingWhenTheMerchantHasTurnedItOff(): void
    {
        $granted = $this->subject(enrolled: true, settingOn: false)
            ->grantIfPasskeyCountsAsTwoFactors(self::CUSTOMER, true);

        $this->assertFalse($granted);
        $this->assertFalse($this->marked);
    }

    /**
     * The storefront and the admin read DIFFERENT settings.
     *
     * A merchant who holds administrators to a stricter rule than shoppers has to be able to say
     * so, and one shared flag would make that impossible. Asserted on the config paths, because
     * that is the mechanism; two rendered sign-ins would agree on an install where both flags
     * happened to match.
     */
    public function testTheTwoAreasReadDifferentSettings(): void
    {
        $this->assertNotSame(
            AdminTwoFactorBridge::XML_PATH_SATISFIES_2FA,
            PasskeySatisfiesTotp::XML_PATH_SATISFIES_2FA,
            'the storefront and the admin must not share this decision'
        );
    }

    protected function subject(bool $enrolled, bool $settingOn): PasskeySatisfiesTotp
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        // The scope is honoured as well as the path. Reading the admin's install-wide flag in
        // store scope would answer for a store view that does not govern it, and a stub that
        // ignored the second argument could not show the difference.
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            fn (string $path, ?string $scope = null) =>
                $path === $this->configPath() && $scope === $this->configScope() && $settingOn
        );

        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('isConfirmed')->willReturn($enrolled);

        $session = $this->createStub(TotpSession::class);
        $session->method('markVerified')->willReturnCallback(function (): void {
            $this->marked = true;
        });

        return new PasskeySatisfiesTotp(
            $scopeConfig,
            $storage,
            $session,
            $this->configPath(),
            $this->configScope()
        );
    }
}
