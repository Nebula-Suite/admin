<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Plugin;

use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Plugin\ResetTotpWithProvider;
use PHPUnit\Framework\TestCase;

/**
 * `security:tfa:reset <user> nebula_totp` must take the secret and recovery codes with it.
 */
class ResetTotpWithProviderTest extends TestCase
{
    public function testResettingNebulaTotpRemovesSecretAndCodes(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $codes = $this->createMock(RecoveryCodes::class);
        $storage->expects($this->once())->method('remove')->with(5);
        $codes->expects($this->once())->method('removeAll')->with(5);

        self::assertTrue((new ResetTotpWithProvider($storage, $codes))->afterResetProviderConfig(
            $this->createMock(UserConfigManagerInterface::class),
            true,
            5,
            'nebula_totp'
        ));
    }

    public function testOtherProvidersAreUntouched(): void
    {
        $storage = $this->createMock(TotpSecretStorage::class);
        $codes = $this->createMock(RecoveryCodes::class);
        $storage->expects($this->never())->method('remove');
        $codes->expects($this->never())->method('removeAll');

        (new ResetTotpWithProvider($storage, $codes))->afterResetProviderConfig(
            $this->createMock(UserConfigManagerInterface::class),
            true,
            5,
            'google'
        );
    }
}
