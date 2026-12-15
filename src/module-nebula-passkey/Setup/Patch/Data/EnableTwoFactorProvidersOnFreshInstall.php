<?php

declare(strict_types=1);

namespace Nebula\Passkey\Setup\Patch\Data;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Names the passkey and Google Authenticator as the providers every administrator sets up, on a new
 * install only.
 *
 * Without a value the first administrator lands on Magento's emailed link page, which needs working
 * mail. The list is cumulative, so applying it to a store that already has administrators would
 * demand a factor they never enrolled. That is why this is a patch and not a config.xml default:
 * a store with any administrator, or with any saved value for the path (an empty one included),
 * is left exactly as it is.
 */
class EnableTwoFactorProvidersOnFreshInstall implements DataPatchInterface
{
    public const PROVIDERS = 'google,nebula_passkey';

    private const PATH = 'twofactorauth/general/force_providers';

    /**
     * @param \Magento\Framework\Setup\ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();

        $hasAdministrators = (int) $connection->fetchOne(
            $connection->select()->from($this->moduleDataSetup->getTable('admin_user'), ['COUNT(*)'])
        ) > 0;
        $configTable = $this->moduleDataSetup->getTable('core_config_data');
        $hasSavedValue = (int) $connection->fetchOne(
            $connection->select()->from($configTable, ['COUNT(*)'])->where('path = ?', self::PATH)
        ) > 0;

        if ($hasAdministrators || $hasSavedValue) {
            return $this;
        }

        $connection->insert($configTable, [
            'scope' => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
            'scope_id' => 0,
            'path' => self::PATH,
            'value' => self::PROVIDERS,
        ]);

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
