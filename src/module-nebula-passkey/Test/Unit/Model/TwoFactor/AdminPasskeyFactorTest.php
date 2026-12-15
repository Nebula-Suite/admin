<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use Magento\Framework\Module\Manager as ModuleManager;
use Magento\TwoFactorAuth\Api\ProviderInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor;
use Nebula\Passkey\Model\TwoFactor\DefaultProviderRelease;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;

/**
 * A passkey registered from My Passkeys has to count as a second factor, and the last one removed
 * has to stop counting. Magento's setup gate only sees the provider, never the credential rows.
 */
class AdminPasskeyFactorTest extends TestCase
{
    private const ADMIN = 5;

    private ProviderInterface&MockObject $provider;
    private UserConfigManagerInterface&MockObject $userConfig;
    private AdminCredentialRepositoryInterface&MockObject $credentials;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(ProviderInterface::class);
        $this->userConfig = $this->createMock(UserConfigManagerInterface::class);
        $this->credentials = $this->createMock(AdminCredentialRepositoryInterface::class);
    }

    public function testRegisteringAPasskeyActivatesTheProviderAndMakesItTheDefault(): void
    {
        $this->provider->method('isActive')->willReturn(false);
        $this->userConfig->method('getDefaultProvider')->willReturn('');

        $this->provider->expects($this->once())->method('activate')->with(self::ADMIN);
        $this->userConfig->expects($this->once())->method('setDefaultProvider')->with(self::ADMIN, Passkey::CODE);

        $this->factor()->registered(self::ADMIN);
    }

    public function testAnotherActiveFactorKeepsBeingTheDefault(): void
    {
        $this->provider->method('isActive')->willReturn(false);
        $this->userConfig->method('getDefaultProvider')->willReturn('google');
        $this->userConfig->method('isProviderConfigurationActive')->with(self::ADMIN, 'google')->willReturn(true);

        $this->provider->expects($this->once())->method('activate')->with(self::ADMIN);
        $this->userConfig->expects($this->never())->method('setDefaultProvider');

        $this->factor()->registered(self::ADMIN);
    }

    public function testAnActiveProviderIsNotActivatedAgain(): void
    {
        $this->provider->method('isActive')->willReturn(true);

        $this->provider->expects($this->never())->method('activate');

        $this->factor()->registered(self::ADMIN);
    }

    public function testRemovingTheLastPasskeyResetsTheProvider(): void
    {
        $this->credentials->method('countByAdminUserId')->with(self::ADMIN)->willReturn(0);

        $this->provider->expects($this->once())->method('resetConfiguration')->with(self::ADMIN);

        $this->factor()->removed(self::ADMIN);
    }

    public function testRemovingOneOfSeveralPasskeysLeavesTheProviderActive(): void
    {
        $this->credentials->method('countByAdminUserId')->with(self::ADMIN)->willReturn(1);

        $this->provider->expects($this->never())->method('resetConfiguration');

        $this->factor()->removed(self::ADMIN);
    }

    public function testAdministratorWithAPasskeyAlreadyIsEnrolledWithoutANewCeremony(): void
    {
        $this->credentials->method('countByAdminUserId')->with(self::ADMIN)->willReturn(1);
        $this->provider->method('isActive')->willReturn(false);
        $this->userConfig->method('getDefaultProvider')->willReturn('');

        $this->provider->expects($this->once())->method('activate')->with(self::ADMIN);

        $this->assertTrue($this->factor()->adoptExisting(self::ADMIN));
    }

    public function testAdministratorWithoutAPasskeyHasNothingToAdopt(): void
    {
        $this->credentials->method('countByAdminUserId')->with(self::ADMIN)->willReturn(0);

        $this->provider->expects($this->never())->method('activate');

        $this->assertFalse($this->factor()->adoptExisting(self::ADMIN));
    }

    public function testStrandedPasskeyHolderGetsTheProviderActivated(): void
    {
        $this->credentials->method('countByAdminUserId')->with(self::ADMIN)->willReturn(1);
        $this->userConfig->method('getProvidersCodes')->with(self::ADMIN)->willReturn([]);
        $this->provider->method('isActive')->willReturn(false);
        $this->userConfig->method('getDefaultProvider')->willReturn('nebula_passkey');
        $this->userConfig->method('isProviderConfigurationActive')->willReturn(false);

        $this->provider->expects($this->once())->method('activate')->with(self::ADMIN);
        $this->userConfig->expects($this->once())->method('setDefaultProvider')->with(self::ADMIN, Passkey::CODE);

        $this->assertTrue($this->factor()->adoptStranded(self::ADMIN));
    }

    public function testStrandedPatchLeavesAnAdminWithAnActiveProviderAlone(): void
    {
        $this->credentials->method('countByAdminUserId')->with(self::ADMIN)->willReturn(1);
        $this->userConfig->method('getProvidersCodes')->with(self::ADMIN)->willReturn(['google']);
        $this->userConfig->method('isProviderConfigurationActive')->with(self::ADMIN, 'google')->willReturn(true);

        $this->provider->expects($this->never())->method('activate');
        $this->userConfig->expects($this->never())->method('setDefaultProvider');

        $this->assertFalse($this->factor()->adoptStranded(self::ADMIN));
    }

    public function testStrandedPatchSkipsAnAdminWithoutAPasskey(): void
    {
        $this->credentials->method('countByAdminUserId')->with(self::ADMIN)->willReturn(0);

        $this->provider->expects($this->never())->method('activate');

        $this->assertFalse($this->factor()->adoptStranded(self::ADMIN));
    }

    public function testRegisteringAndRemovingDoNothingWhenTwoFactorAuthIsDisabled(): void
    {
        $tfa = $this->createMock(TfaInterface::class);
        $tfa->expects($this->never())->method('getProvider');
        $this->userConfig->expects($this->never())->method('setDefaultProvider');
        $this->credentials->method('countByAdminUserId')->willReturn(0);

        $factor = new AdminPasskeyFactor($tfa, $this->userConfig, $this->credentials, $this->modules(false), new DefaultProviderRelease());
        $factor->registered(self::ADMIN);
        $factor->removed(self::ADMIN);
    }

    private function modules(bool $enabled): ModuleManager
    {
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->with('Magento_TwoFactorAuth')->willReturn($enabled);

        return $modules;
    }

    private function factor(): AdminPasskeyFactor
    {
        $tfa = $this->createMock(TfaInterface::class);
        $tfa->method('getProvider')->with(Passkey::CODE)->willReturn($this->provider);

        return new AdminPasskeyFactor($tfa, $this->userConfig, $this->credentials, $this->modules(true), new DefaultProviderRelease());
    }
}
