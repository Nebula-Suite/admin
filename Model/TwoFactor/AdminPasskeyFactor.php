<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\Framework\Module\Manager as ModuleManager;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;

/**
 * Keeps the `nebula_passkey` provider in step with the passkeys an administrator actually holds.
 *
 * Magento's setup gate only sees providers, never credential rows, so a passkey registered on My
 * Passkeys counts as a second factor only once the provider is active. The reverse matters more: an
 * active provider with no credential behind it is a challenge nobody can answer.
 *
 * Holds `TfaInterface`, so callers take it as a proxy, and so does this class for the two Magento
 * services: with `Magento_TwoFactorAuth` disabled they have no preference, and every method here is
 * then a no-op because there is no provider to keep in step.
 */
class AdminPasskeyFactor
{
    private const TFA_MODULE = 'Magento_TwoFactorAuth';

    /**
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $tfa
     * @param \Magento\TwoFactorAuth\Api\UserConfigManagerInterface $userConfig
     * @param \Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface $credentials
     * @param \Magento\Framework\Module\Manager $moduleManager
     * @param DefaultProviderRelease $defaultProvider
     */
    public function __construct(
        private readonly TfaInterface $tfa,
        private readonly UserConfigManagerInterface $userConfig,
        private readonly AdminCredentialRepositoryInterface $credentials,
        private readonly ModuleManager $moduleManager,
        private readonly DefaultProviderRelease $defaultProvider
    ) {
    }

    /**
     * A passkey was just registered: make the provider active. It becomes the default only when no
     * other active provider already is, so adding a passkey never changes how somebody signs in.
     *
     * @param int $userId
     * @return void
     */
    public function registered(int $userId): void
    {
        if (!$this->moduleManager->isEnabled(self::TFA_MODULE)) {
            return;
        }

        $provider = $this->tfa->getProvider(Passkey::CODE);
        if ($provider === null || $provider->isActive($userId)) {
            return;
        }

        $provider->activate($userId);

        $default = $this->userConfig->getDefaultProvider($userId);
        if ($default === '' || !$this->userConfig->isProviderConfigurationActive($userId, $default)) {
            $this->userConfig->setDefaultProvider($userId, Passkey::CODE);
        }
    }

    /**
     * An administrator who already holds a passkey asked to set one up. Registering again on the
     * same authenticator is refused by the browser, and a second ceremony would prove nothing the
     * first did not, so the provider is activated and the caller sends them to the challenge.
     *
     * @param int $userId
     * @return bool Whether a passkey existed and the provider is now active
     */
    public function adoptExisting(int $userId): bool
    {
        if ($this->credentials->countByAdminUserId($userId) === 0) {
            return false;
        }

        $this->registered($userId);

        return true;
    }

    /**
     * An administrator registered a passkey before it counted as a provider, so they hold a credential
     * and no active provider at all. Anyone with another active provider is left exactly as they are.
     *
     * @param int $userId
     * @return bool Whether the provider was activated
     */
    public function adoptStranded(int $userId): bool
    {
        if (!$this->moduleManager->isEnabled(self::TFA_MODULE)) {
            return false;
        }

        if ($this->credentials->countByAdminUserId($userId) === 0) {
            return false;
        }

        foreach ($this->userConfig->getProvidersCodes($userId) as $code) {
            if ($this->userConfig->isProviderConfigurationActive($userId, (string) $code)) {
                return false;
            }
        }

        $this->registered($userId);

        return true;
    }

    /**
     * A passkey was removed: when it was the last one, reset the provider so the administrator is
     * set up again instead of challenged for a credential they no longer have.
     *
     * @param int $userId
     * @return void
     */
    public function removed(int $userId): void
    {
        if (!$this->moduleManager->isEnabled(self::TFA_MODULE)) {
            return;
        }

        if ($this->credentials->countByAdminUserId($userId) > 0) {
            return;
        }

        $this->tfa->getProvider(Passkey::CODE)?->resetConfiguration($userId);
        $this->defaultProvider->release($this->userConfig, $userId, Passkey::CODE);
    }
}
