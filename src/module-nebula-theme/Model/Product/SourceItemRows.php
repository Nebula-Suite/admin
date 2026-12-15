<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\ObjectManagerInterface;

/**
 * A product's stock per source, in the shape core's Sources panel posts as `sources[assigned_sources]`.
 *
 * Shared by the stock section, which renders these rows, and the save guard, which posts them back when the
 * section did not render. MSI types are resolved by name so the class loads on a shop with MSI disabled.
 */
class SourceItemRows
{
    private const MODULE = 'Magento_InventoryCatalogAdminUi';
    private const NOTIFY_MODULE = 'Magento_InventoryLowQuantityNotification';
    private const NOTIFY_CONFIG_PATH = 'cataloginventory/item_options/notify_stock_qty';

    public function __construct(
        private readonly ModuleManager $moduleManager,
        private readonly ObjectManagerInterface $objectManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Whether a product of this type keeps its stock per source, as core's form does in multi-source mode.
     *
     * @param string $typeId
     * @return bool False with MSI disabled, in single-source mode, or for a type holding no stock of its own.
     */
    public function isPerSource(string $typeId): bool
    {
        if (!$this->moduleManager->isEnabled(self::MODULE)) {
            return false;
        }

        return $this->objectManager
                ->get(\Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface::class)
                ->execute($typeId)
            && !$this->objectManager->get(\Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface::class)->execute();
    }

    /**
     * The stored rows for a SKU, low-stock threshold included.
     *
     * @param string $sku
     * @return list<array<string, mixed>>
     */
    public function forSku(string $sku): array
    {
        $rows = $this->objectManager
            ->get(\Magento\InventoryCatalogAdminUi\Model\GetSourceItemsDataBySku::class)
            ->execute($sku);

        return array_values(array_map(fn (array $row) => $this->withNotifyQty($row, $sku), $rows));
    }

    /**
     * The row a new product starts with: the default source, empty and in stock.
     *
     * Core's form starts with no source and an "Assign Sources" button. Until Nebula has that button, a new
     * product would otherwise have no way to receive stock at all.
     *
     * @return list<array<string, mixed>>
     */
    public function forNewProduct(): array
    {
        $code = $this->objectManager
            ->get(\Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface::class)
            ->getCode();
        $source = $this->objectManager->get(\Magento\InventoryApi\Api\SourceRepositoryInterface::class)->get($code);

        return [[
            'source_code' => $code,
            'quantity' => 0,
            'status' => 1,
            'name' => (string) $source->getName(),
            'source_status' => (bool) $source->isEnabled(),
            'notify_stock_qty' => $this->scopeConfig->getValue(self::NOTIFY_CONFIG_PATH),
            'notify_stock_qty_use_default' => '1',
        ]];
    }

    /**
     * Every source a product can be assigned to, as core's "Assign Sources" listing offers them.
     *
     * @return list<array{code: string, name: string}>
     */
    public function selectableSources(): array
    {
        $sources = [];
        foreach ($this->objectManager->get(\Magento\InventoryApi\Api\SourceRepositoryInterface::class)->getList()->getItems() as $source) {
            $sources[] = ['code' => (string) $source->getSourceCode(), 'name' => (string) $source->getName()];
        }

        return $sources;
    }

    /**
     * The configured low-stock threshold a newly assigned source starts with.
     *
     * @return mixed
     */
    public function notifyDefault(): mixed
    {
        return $this->scopeConfig->getValue(self::NOTIFY_CONFIG_PATH);
    }

    /**
     * @param array<string, mixed> $row one assigned source as core's form posts it
     * @param string $sku
     * @return array<string, mixed>
     */
    private function withNotifyQty(array $row, string $sku): array
    {
        $stored = null;
        if ($this->moduleManager->isEnabled(self::NOTIFY_MODULE)) {
            $data = $this->objectManager
                ->get(\Magento\InventoryLowQuantityNotification\Model\ResourceModel\SourceItemConfiguration\GetData::class)
                ->execute((string) $row['source_code'], $sku);
            $stored = $data['notify_stock_qty'] ?? null;
        }

        $row['notify_stock_qty'] = $stored ?? $this->scopeConfig->getValue(self::NOTIFY_CONFIG_PATH);
        $row['notify_stock_qty_use_default'] = $stored === null ? '1' : '0';

        return $row;
    }
}
