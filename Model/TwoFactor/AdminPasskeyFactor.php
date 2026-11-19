<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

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
 * Holds `TfaInterface`, so callers take it as a proxy.
 */
class AdminPasskeyFactor
{
    /**
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $tfa
     * @param \Magento\TwoFactorAuth\Api\UserConfigManagerInterface $userConfig
     * @param \Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface $credentials
     */
    public function __construct(
        private readonly TfaInterface $tfa,
        private readonly UserConfigManagerInterface $userConfig,
        private readonly AdminCredentialRepositoryInterface $credentials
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
     * A passkey was removed: when it was the last one, reset the provider so the administrator is
     * set up again instead of challenged for a credential they no longer have.
     *
     * @param int $userId
     * @return void
     */
    public function removed(int $userId): void
    {
        if ($this->credentials->countByAdminUserId($userId) > 0) {
            return;
        }

        $this->tfa->getProvider(Passkey::CODE)?->resetConfiguration($userId);
    }
}
