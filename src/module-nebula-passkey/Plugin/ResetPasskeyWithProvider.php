<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin;

use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;
use Nebula\Passkey\Model\TwoFactor\DefaultProviderRelease;
use Nebula\Passkey\Model\TwoFactor\Engine\Passkey;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;

/**
 * `bin/magento security:tfa:reset <user> nebula_passkey` only clears `tfa_user_config`. The
 * credentials are removed here, otherwise the next visit to the setup page adopts them again and
 * the reset changes nothing, which is the one thing a reset after a lost device must not do.
 * Resetting either Nebula provider also releases `default_provider` when it still names it.
 */
class ResetPasskeyWithProvider
{
    /**
     * @param AdminCredentialRepositoryInterface $credentials
     * @param DefaultProviderRelease $defaultProvider
     */
    public function __construct(
        private readonly AdminCredentialRepositoryInterface $credentials,
        private readonly DefaultProviderRelease $defaultProvider
    ) {
    }

    /**
     * @param UserConfigManagerInterface $subject
     * @param bool $result
     * @param int $userId
     * @param string $providerCode
     * @return bool
     */
    public function afterResetProviderConfig(
        UserConfigManagerInterface $subject,
        bool $result,
        int $userId,
        string $providerCode
    ): bool {
        if ($providerCode === Passkey::CODE) {
            foreach ($this->credentials->getByAdminUserId($userId) as $credential) {
                $this->credentials->delete($credential);
            }
        }

        if ($providerCode === Passkey::CODE || $providerCode === Totp::CODE) {
            $this->defaultProvider->release($subject, $userId, $providerCode);
        }

        return $result;
    }
}
