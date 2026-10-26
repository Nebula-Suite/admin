<?php

declare(strict_types=1);

namespace Nebula\Core\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\Core\Model\Config\Theme;

/**
 * Carries the four per-screen "edit tabs" toggles over to the single
 * `nebula/theme/use_tabbed_edit_layouts` setting.
 *
 * Without it a shop that had tabs on silently gets the plain forms back, since
 * the new path reads as unset. A scope turns the new setting on when any old
 * toggle was on there. A value already stored for the new path is kept, and the
 * old rows are left in place because nothing reads them any more.
 */
class MigrateTabbedEditLayoutsConfig implements DataPatchInterface
{
    public const LEGACY_PATHS = [
        'nebula/theme/enable_product_edit_tabs',
        'nebula/theme/enable_cms_page_edit_tabs',
        'nebula/theme/enable_cms_block_edit_tabs',
        'nebula/theme/enable_landing_page_edit_tabs',
    ];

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

        try {
            $connection = $this->moduleDataSetup->getConnection();
            $table = $this->moduleDataSetup->getTable('core_config_data');

            $rows = $connection->fetchAll(
                $connection->select()
                    ->from($table, ['scope', 'scope_id', 'path', 'value'])
                    ->where('path IN (?)', [...self::LEGACY_PATHS, Theme::XML_PATH_USE_TABBED_EDIT_LAYOUTS])
            );

            $enabled = [];
            $taken = [];
            foreach ($rows as $row) {
                $scope = $row['scope'] . '/' . $row['scope_id'];
                if ($row['path'] === Theme::XML_PATH_USE_TABBED_EDIT_LAYOUTS) {
                    $taken[$scope] = true;
                } elseif ((string) $row['value'] === '1') {
                    $enabled[$scope] = ['scope' => $row['scope'], 'scope_id' => (int) $row['scope_id']];
                }
            }

            foreach (array_diff_key($enabled, $taken) as $target) {
                $connection->insert($table, [
                    'scope' => $target['scope'],
                    'scope_id' => $target['scope_id'],
                    'path' => Theme::XML_PATH_USE_TABBED_EDIT_LAYOUTS,
                    'value' => '1',
                ]);
            }
        } finally {
            $this->moduleDataSetup->endSetup();
        }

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
