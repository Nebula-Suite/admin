<?php

declare(strict_types=1);

namespace Nebula\Passkey\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\Passkey\Model\TwoFactor\AdminTotpFactor;

/**
 * Activates `nebula_totp` for administrators who confirmed an authenticator app before it was a
 * provider, so Magento's gate challenges them for it instead of sending them to setup.
 *
 * Providers they already have stay active and stay their default, and nobody gets a default they
 * did not have. Activating an active provider is
 * a no-op, so a second run changes nothing.
 */
class ActivateTotpProviderForExistingSecrets implements DataPatchInterface
{
    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param AdminTotpFactor $totpFactor
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly AdminTotpFactor $totpFactor
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $userIds = $connection->fetchCol(
            $connection->select()
                ->from($this->moduleDataSetup->getTable('admin_totp_secret'), ['admin_user_id'])
                ->where('confirmed_at IS NOT NULL')
        );

        foreach ($userIds as $userId) {
            $this->totpFactor->confirmed((int) $userId, false);
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
