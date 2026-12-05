<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\TwoFactor;

use Magento\Framework\Module\Manager as ModuleManager;
use Magento\TwoFactorAuth\Api\ProviderInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Nebula\Passkey\Model\TwoFactor\AdminTotpFactor;
use Nebula\Passkey\Model\TwoFactor\DefaultProviderRelease;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The `nebula_totp` provider follows the confirmed secret, in both directions.
 */
class AdminTotpFactorTest extends TestCase
{
    private const ADMIN = 5;

    private ProviderInterface&MockObject $provider;
    private UserConfigManagerInterface&MockObject $userConfig;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(ProviderInterface::class);
        $this->userConfig = $this->createMock(UserConfigManagerInterface::class);
    }

    /**
     * @param bool $tfaEnabled
     * @param bool $registered Whether the pool knows `nebula_totp`.
     * @return AdminTotpFactor
     */
    private function factor(bool $tfaEnabled = true, bool $registered = true): AdminTotpFactor
    {
        $tfa = $this->createMock(TfaInterface::class);
        $tfa->method('getProvider')->with(Totp::CODE)->willReturn($registered ? $this->provider : null);
        $modules = $this->createMock(ModuleManager::class);
        $modules->method('isEnabled')->with('Magento_TwoFactorAuth')->willReturn($tfaEnabled);

        return new AdminTotpFactor($tfa, $this->userConfig, $modules, new DefaultProviderRelease());
    }

    public function testConfirmingActivatesAndBecomesDefaultWhenNoneIsActive(): void
    {
        $this->provider->method('isActive')->willReturn(false);
        $this->userConfig->method('getDefaultProvider')->willReturn('');

        $this->provider->expects($this->once())->method('activate')->with(self::ADMIN);
        $this->userConfig->expects($this->once())->method('setDefaultProvider')->with(self::ADMIN, Totp::CODE);

        $this->factor()->confirmed(self::ADMIN);
    }

    public function testConfirmingKeepsAnotherActiveDefault(): void
    {
        $this->provider->method('isActive')->willReturn(false);
        $this->userConfig->method('getDefaultProvider')->willReturn('google');
        $this->userConfig->method('isProviderConfigurationActive')->with(self::ADMIN, 'google')->willReturn(true);

        $this->provider->expects($this->once())->method('activate');
        $this->userConfig->expects($this->never())->method('setDefaultProvider');

        $this->factor()->confirmed(self::ADMIN);
    }

    public function testConfirmingNeverSetsADefaultWhenNotAllowed(): void
    {
        $this->provider->method('isActive')->willReturn(false);
        $this->userConfig->method('getDefaultProvider')->willReturn('');

        $this->provider->expects($this->once())->method('activate')->with(self::ADMIN);
        $this->userConfig->expects($this->never())->method('setDefaultProvider');

        $this->factor()->confirmed(self::ADMIN, false);
    }

    public function testActiveProviderIsLeftAlone(): void
    {
        $this->provider->method('isActive')->willReturn(true);
        $this->provider->expects($this->never())->method('activate');

        $this->factor()->confirmed(self::ADMIN);
    }

    public function testDisablingResetsTheProvider(): void
    {
        $this->provider->expects($this->once())->method('resetConfiguration')->with(self::ADMIN);

        $this->factor()->disabled(self::ADMIN);
    }

    public function testDisablingHandsTheDefaultToAnotherActiveProvider(): void
    {
        $this->userConfig->method('getDefaultProvider')->willReturn(Totp::CODE);
        $this->userConfig->method('getProvidersCodes')->willReturn(['google', 'authy']);
        $this->userConfig->method('isProviderConfigurationActive')
            ->willReturnMap([[self::ADMIN, 'google', false], [self::ADMIN, 'authy', true]]);

        $this->userConfig->expects($this->once())->method('setDefaultProvider')->with(self::ADMIN, 'authy');

        $this->factor()->disabled(self::ADMIN);
    }

    public function testDisablingClearsTheDefaultWhenNothingElseIsActive(): void
    {
        $this->userConfig->method('getDefaultProvider')->willReturn(Totp::CODE);
        $this->userConfig->method('getProvidersCodes')->willReturn([]);

        $this->userConfig->expects($this->once())->method('setDefaultProvider')->with(self::ADMIN, '');

        $this->factor()->disabled(self::ADMIN);
    }

    public function testDisablingLeavesAnotherDefaultAlone(): void
    {
        $this->userConfig->method('getDefaultProvider')->willReturn('google');
        $this->userConfig->expects($this->never())->method('setDefaultProvider');

        $this->factor()->disabled(self::ADMIN);
    }

    public function testNoOpWithoutMagentoTwoFactorAuth(): void
    {
        $this->provider->expects($this->never())->method('activate');
        $this->provider->expects($this->never())->method('resetConfiguration');

        $factor = $this->factor(false);
        $factor->confirmed(self::ADMIN);
        $factor->disabled(self::ADMIN);
    }

    public function testNoOpWhileTheProviderIsNotRegistered(): void
    {
        $this->userConfig->expects($this->never())->method('setDefaultProvider');

        $factor = $this->factor(true, false);
        $factor->confirmed(self::ADMIN);
        $factor->disabled(self::ADMIN);
    }
}
