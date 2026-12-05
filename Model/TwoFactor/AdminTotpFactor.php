<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\Framework\Module\Manager as ModuleManager;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;

/**
 * Keeps the `nebula_totp` provider in step with the administrator's confirmed TOTP secret.
 *
 * The secret in `admin_totp_secret` is the credential; Magento's `tfa_user_config` only records
 * that the provider is active. Confirming turns the provider on, disabling turns it off, so the
 * gate never challenges for a secret that is gone. Takes the Magento services as proxies: with
 * `Magento_TwoFactorAuth` disabled they have no preference and every method is a no-op.
 */
class AdminTotpFactor
{
    private const TFA_MODULE = 'Magento_TwoFactorAuth';

    /**
     * @param TfaInterface $tfa
     * @param UserConfigManagerInterface $userConfig
     * @param ModuleManager $moduleManager
     * @param DefaultProviderRelease $defaultProvider
     */
    public function __construct(
        private readonly TfaInterface $tfa,
        private readonly UserConfigManagerInterface $userConfig,
        private readonly ModuleManager $moduleManager,
        private readonly DefaultProviderRelease $defaultProvider
    ) {
    }

    /**
     * A secret was confirmed: activate the provider, and make it the default only when no other
     * active provider is, so enrolling never changes how somebody signs in.
     *
     * @param int $userId
     * @param bool $mayBecomeDefault false when activating on behalf of the administrator (the setup patch)
     * @return void
     */
    public function confirmed(int $userId, bool $mayBecomeDefault = true): void
    {
        if (!$this->moduleManager->isEnabled(self::TFA_MODULE)) {
            return;
        }

        $provider = $this->tfa->getProvider(Totp::CODE);
        if ($provider === null || $provider->isActive($userId)) {
            return;
        }

        $provider->activate($userId);
        if (!$mayBecomeDefault) {
            return;
        }

        $default = $this->userConfig->getDefaultProvider($userId);
        if ($default === '' || !$this->userConfig->isProviderConfigurationActive($userId, $default)) {
            $this->userConfig->setDefaultProvider($userId, Totp::CODE);
        }
    }

    /**
     * The secret was removed: reset the provider so the administrator is set up again instead of
     * challenged for a code they can no longer produce.
     *
     * @param int $userId
     * @return void
     */
    public function disabled(int $userId): void
    {
        if (!$this->moduleManager->isEnabled(self::TFA_MODULE)) {
            return;
        }

        $this->tfa->getProvider(Totp::CODE)?->resetConfiguration($userId);
        $this->defaultProvider->release($this->userConfig, $userId, Totp::CODE);
    }
}
