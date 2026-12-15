<?php

declare(strict_types=1);

namespace Nebula\Passkey\Plugin;

use Nebula\Passkey\Model\Totp\AdminTwoStep;
use Nebula\Passkey\Model\TwoFactor\AdminTotpFactor;

/**
 * Every admin path that confirms or removes a TOTP secret (account page, nebula:two-step:reset)
 * goes through AdminTwoStep, so hooking it here keeps the Magento provider in step for all of them.
 */
class KeepTotpProviderInStep
{
    /**
     * @param AdminTotpFactor $totpFactor
     */
    public function __construct(private readonly AdminTotpFactor $totpFactor)
    {
    }

    /**
     * @param AdminTwoStep $subject
     * @param string[]|null $result
     * @param int $adminUserId
     * @param string $code
     * @return string[]|null
     */
    public function afterConfirmEnrolment(AdminTwoStep $subject, ?array $result, int $adminUserId, string $code): ?array
    {
        if ($result !== null) {
            $this->totpFactor->confirmed($adminUserId);
        }

        return $result;
    }

    /**
     * @param AdminTwoStep $subject
     * @param null $result
     * @param int $adminUserId
     * @return void
     */
    public function afterDisable(AdminTwoStep $subject, $result, int $adminUserId): void
    {
        $this->totpFactor->disabled($adminUserId);
    }
}
