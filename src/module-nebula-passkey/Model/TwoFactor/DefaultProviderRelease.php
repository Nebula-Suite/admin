<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\TwoFactor;

use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;

/**
 * Magento keeps `default_provider` apart from the provider rows, so resetting a provider leaves the
 * select page naming one the administrator can no longer use.
 */
class DefaultProviderRelease
{
    /**
     * Hands the default to another active provider, or clears it, when it still names $providerCode.
     *
     * @param UserConfigManagerInterface $userConfig
     * @param int $userId
     * @param string $providerCode
     * @return void
     */
    public function release(UserConfigManagerInterface $userConfig, int $userId, string $providerCode): void
    {
        if ($userConfig->getDefaultProvider($userId) !== $providerCode) {
            return;
        }

        $next = '';
        foreach ($userConfig->getProvidersCodes($userId) as $code) {
            if ((string) $code !== $providerCode && $userConfig->isProviderConfigurationActive($userId, (string) $code)) {
                $next = (string) $code;
                break;
            }
        }

        $userConfig->setDefaultProvider($userId, $next);
    }
}
