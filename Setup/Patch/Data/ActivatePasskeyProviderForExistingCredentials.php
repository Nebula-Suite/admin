<?php

declare(strict_types=1);

namespace Nebula\Passkey\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor;

/**
 * Activates `nebula_passkey` for administrators who registered a passkey before it was a provider.
 *
 * Their `tfa_user_config` row has no providers, so once the 2FA setup grace ends every password
 * login lands on the provider setup screen. Users with any active provider are not touched, which
 * also makes a second run a no-op.
 */
class ActivatePasskeyProviderForExistingCredentials implements DataPatchInterface
{
    /**
     * @param \Magento\Framework\Setup\ModuleDataSetupInterface $moduleDataSetup
     * @param \Nebula\Passkey\Model\TwoFactor\AdminPasskeyFactor $passkeyFactor
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly AdminPasskeyFactor $passkeyFactor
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
                ->distinct()
                ->from($this->moduleDataSetup->getTable('admin_passkey_credential'), ['admin_user_id'])
        );

        foreach ($userIds as $userId) {
            $this->passkeyFactor->adoptStranded((int) $userId);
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
