<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\TwoFactorAuth\Api\ProviderInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Nebula\Passkey\Plugin\DefaultForcedProviders;
use PHPUnit\Framework\TestCase;

/**
 * A shop that names no provider gets Google and the passkey; a shop that names any keeps its choice.
 */
class DefaultForcedProvidersTest extends TestCase
{
    public function testAnEmptySettingFallsBackToGoogleAndThePasskey(): void
    {
        $google = $this->createStub(ProviderInterface::class);
        $passkey = $this->createStub(ProviderInterface::class);

        $result = $this->plugin('')->afterGetForcedProviders(
            $this->tfa(['google' => $google, 'nebula_passkey' => $passkey]),
            []
        );

        $this->assertSame([$google, $passkey], $result);
    }

    public function testAMissingSettingFallsBackToo(): void
    {
        $google = $this->createStub(ProviderInterface::class);

        $result = $this->plugin(null)->afterGetForcedProviders($this->tfa(['google' => $google]), []);

        $this->assertSame([$google], $result);
    }

    public function testExplicitProvidersAreKept(): void
    {
        $duo = $this->createStub(ProviderInterface::class);

        $result = $this->plugin('duo_security')->afterGetForcedProviders($this->tfa([]), [$duo]);

        $this->assertSame([$duo], $result);
    }

    public function testAnExplicitChoiceOfADisabledProviderIsNotReplaced(): void
    {
        $result = $this->plugin('duo_security')->afterGetForcedProviders($this->tfa([]), []);

        $this->assertSame([], $result);
    }

    private function plugin(?string $configured): DefaultForcedProviders
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($configured);

        return new DefaultForcedProviders($config);
    }

    /**
     * @param array<string, ProviderInterface> $providers
     */
    private function tfa(array $providers): TfaInterface
    {
        $tfa = $this->createStub(TfaInterface::class);
        $tfa->method('getProvider')->willReturnCallback(
            static fn (string $code): ?ProviderInterface => $providers[$code] ?? null
        );

        return $tfa;
    }
}
