<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Plugin;

use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Nebula\Passkey\Api\V1\Data\AdminCredentialInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\TwoFactor\DefaultProviderRelease;
use Nebula\Passkey\Plugin\ResetPasskeyWithProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * `security:tfa:reset <user> nebula_passkey` must take the credentials with it, or the setup page
 * adopts them straight back.
 */
class ResetPasskeyWithProviderTest extends TestCase
{
    private AdminCredentialRepositoryInterface&MockObject $credentials;

    protected function setUp(): void
    {
        $this->credentials = $this->createMock(AdminCredentialRepositoryInterface::class);
    }

    private function reset(string $providerCode, UserConfigManagerInterface $config): bool
    {
        return (new ResetPasskeyWithProvider($this->credentials, new DefaultProviderRelease()))
            ->afterResetProviderConfig($config, true, 5, $providerCode);
    }

    public function testResettingNebulaPasskeyDeletesEveryCredential(): void
    {
        $first = $this->createMock(AdminCredentialInterface::class);
        $second = $this->createMock(AdminCredentialInterface::class);
        $this->credentials->method('getByAdminUserId')->with(5)->willReturn([$first, $second]);
        $this->credentials->expects($this->exactly(2))->method('delete');

        self::assertTrue($this->reset('nebula_passkey', $this->createMock(UserConfigManagerInterface::class)));
    }

    public function testOtherProvidersAreUntouched(): void
    {
        $config = $this->createMock(UserConfigManagerInterface::class);
        $this->credentials->expects($this->never())->method('delete');
        $config->expects($this->never())->method('setDefaultProvider');

        $this->reset('google', $config);
    }

    public function testDefaultNamingTheResetProviderIsReleased(): void
    {
        $config = $this->createMock(UserConfigManagerInterface::class);
        $config->method('getDefaultProvider')->willReturn('nebula_totp');
        $config->method('getProvidersCodes')->willReturn(['nebula_passkey']);
        $config->method('isProviderConfigurationActive')->willReturn(true);
        $config->expects($this->once())->method('setDefaultProvider')->with(5, 'nebula_passkey');

        $this->reset('nebula_totp', $config);
    }
}
