<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\TwoFactorAuth\Api\ProviderInterface;
use Magento\TwoFactorAuth\Api\TfaInterface;
use Nebula\Passkey\Setup\Patch\Data\EnableTwoFactorProvidersOnFreshInstall;

/**
 * Falls back to the authenticator app and the passkey when the store names no provider at all.
 *
 * A shop made before Nebula set the defaults has `twofactorauth/general/force_providers` empty,
 * which leaves an administrator on Magento's emailed configuration page once the setup window
 * ends. Any stored value, even one naming a provider that is disabled, is the shop's own choice
 * and is returned untouched.
 */
class DefaultForcedProviders
{
    /**
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param \Magento\TwoFactorAuth\Api\TfaInterface $subject
     * @param ProviderInterface[] $result
     * @return ProviderInterface[]
     */
    public function afterGetForcedProviders(TfaInterface $subject, array $result): array
    {
        if ($result !== [] || !empty($this->scopeConfig->getValue(TfaInterface::XML_PATH_FORCED_PROVIDERS))) {
            return $result;
        }

        $providers = [];
        foreach (explode(',', EnableTwoFactorProvidersOnFreshInstall::PROVIDERS) as $code) {
            $provider = $subject->getProvider($code);
            if ($provider !== null) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }
}
