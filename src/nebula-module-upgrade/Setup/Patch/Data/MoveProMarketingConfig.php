<?php

declare(strict_types=1);

namespace Nebula\Upgrade\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Copies the settings saved under `nebula_pro_marketing/` to `nebula_upgrade/`, in every scope.
 *
 * The module was renamed, so a shop that tuned its upgrade prompts would otherwise fall back to
 * the defaults. A value already saved under the new path wins, and the old rows stay in place.
 */
class MoveProMarketingConfig implements DataPatchInterface
{
    public const OLD_PREFIX = 'nebula_pro_marketing/';

    public const NEW_PREFIX = 'nebula_upgrade/';

    private const TABLE = 'core_config_data';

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
        $this->moduleDataSetup->startSetup();

        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable(self::TABLE);

        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table, ['scope', 'scope_id', 'path', 'value'])
                ->where('path LIKE ?', str_replace('_', '\_', self::OLD_PREFIX) . '%')
        );

        foreach ($rows as $row) {
            $target = self::NEW_PREFIX . substr((string) $row['path'], strlen(self::OLD_PREFIX));
            $exists = (int) $connection->fetchOne(
                $connection->select()
                    ->from($table, ['COUNT(*)'])
                    ->where('scope = ?', $row['scope'])
                    ->where('scope_id = ?', $row['scope_id'])
                    ->where('path = ?', $target)
            );
            if ($exists > 0) {
                continue;
            }
            $connection->insert($table, [
                'scope' => $row['scope'],
                'scope_id' => $row['scope_id'],
                'path' => $target,
                'value' => $row['value'],
            ]);
        }

        $this->moduleDataSetup->endSetup();

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function getAliases(): array
    {
        return [];
    }
}
