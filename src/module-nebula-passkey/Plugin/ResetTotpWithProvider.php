<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin;

use Magento\TwoFactorAuth\Api\UserConfigManagerInterface;
use Nebula\Passkey\Model\Totp\RecoveryCodes;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\TwoFactor\Engine\Totp;

/**
 * `bin/magento security:tfa:reset <user> nebula_totp` only clears `tfa_user_config`, never the
 * provider class, so the secret and its recovery codes are removed here. Otherwise the admin would
 * re-enrol while the old codes still unlocked the account.
 */
class ResetTotpWithProvider
{
    /**
     * @param TotpSecretStorage $secretStorage Bound to the admin table in di.xml.
     * @param RecoveryCodes $recoveryCodes Bound to the admin table in di.xml.
     */
    public function __construct(
        private readonly TotpSecretStorage $secretStorage,
        private readonly RecoveryCodes $recoveryCodes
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
        if ($providerCode === Totp::CODE) {
            $this->secretStorage->remove($userId);
            $this->recoveryCodes->removeAll($userId);
        }

        return $result;
    }
}
