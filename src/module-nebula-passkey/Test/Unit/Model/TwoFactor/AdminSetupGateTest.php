<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\TwoFactorAuth\Api\ProviderInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\TwoFactor\AdminSetupGate;
use Nebula\Passkey\Model\TwoFactor\SetupGracePeriod;

/**
 * Grace only ever postpones first enrolment, never a challenge for a factor that is already active.
 */
class AdminSetupGateTest extends TestCase
{
    private const ADMIN = 5;
    private const CREATED = '2026-11-18 09:00:00';
    private const CREATED_TS = 1794992400;

    public function testANewAdministratorWithNoFactorIsInGrace(): void
    {
        $gate = $this->gate(active: 0);

        $this->assertTrue($gate->needsSetup(self::ADMIN));
        $this->assertSame(3600, $gate->graceSecondsLeft($this->user(), self::CREATED_TS + 23 * 3600));
    }

    public function testGraceIsOverWhenTheWindowHasClosed(): void
    {
        $this->assertSame(0, $this->gate(active: 0)->graceSecondsLeft($this->user(), self::CREATED_TS + 24 * 3600));
    }

    public function testAnAdministratorWithAnyActiveFactorIsNeverInGrace(): void
    {
        $gate = $this->gate(active: 1);

        $this->assertFalse($gate->needsSetup(self::ADMIN));
        $this->assertSame(0, $gate->graceSecondsLeft($this->user(), self::CREATED_TS));
    }

    public function testNothingToSetUpWhenTheInstallNamesNoProviders(): void
    {
        $gate = $this->gate(active: 0, providers: 0);

        $this->assertFalse($gate->needsSetup(self::ADMIN));
        $this->assertSame(0, $gate->graceSecondsLeft($this->user(), self::CREATED_TS));
    }

    public function testAnInstallThatForcesNoProviderStillLetsANewAdministratorInDuringTheWindow(): void
    {
        $gate = $this->gate(active: 0, providers: 0);

        $this->assertSame(3600, $gate->loginGraceSecondsLeft($this->user(), self::CREATED_TS + 23 * 3600));
        $this->assertSame(0, $gate->loginGraceSecondsLeft($this->user(), self::CREATED_TS + 24 * 3600));
    }

    public function testLoginGraceMatchesSetupGraceWhenProvidersAreForced(): void
    {
        $this->assertSame(3600, $this->gate(active: 0)->loginGraceSecondsLeft($this->user(), self::CREATED_TS + 23 * 3600));
        $this->assertSame(0, $this->gate(active: 1)->loginGraceSecondsLeft($this->user(), self::CREATED_TS));
    }

    /**
     * @param int $active How many of the two providers are active
     * @param int $providers How many providers the install names
     * @return \Nebula\Passkey\Model\TwoFactor\AdminSetupGate
     */
    private function gate(int $active, int $providers = 2): AdminSetupGate
    {
        $all = [];
        for ($i = 0; $i < $providers; $i++) {
            $all[] = $this->createStub(ProviderInterface::class);
        }

        $tfa = $this->createStub(TfaInterface::class);
        $tfa->method('getUserProviders')->willReturn($all);
        $tfa->method('getProvidersToActivate')->willReturn(array_slice($all, $active));

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('24');

        return new AdminSetupGate($tfa, new SetupGracePeriod($config));
    }

    /**
     * @return \Magento\User\Model\User
     */
    private function user(): User
    {
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(self::ADMIN);
        $user->method('getData')->willReturnMap([['created', null, self::CREATED]]);

        return $user;
    }
}
