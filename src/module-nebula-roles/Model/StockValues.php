<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\Framework\DataObject;

/**
 * The stock item fields behind the "Edit product inventory" permission, as stored.
 */
final class StockValues
{
    public const RESOURCE = 'Nebula_Roles::product_inventory';

    public const USE_CONFIG = [
        'use_config_manage_stock',
        'use_config_min_qty',
        'use_config_min_sale_qty',
        'use_config_max_sale_qty',
        'use_config_backorders',
        'use_config_notify_stock_qty',
        'use_config_enable_qty_inc',
        'use_config_qty_increments',
    ];

    public const CODES = [
        'qty',
        'is_in_stock',
        'manage_stock',
        'min_qty',
        'min_sale_qty',
        'max_sale_qty',
        'is_qty_decimal',
        'is_decimal_divided',
        'backorders',
        'notify_stock_qty',
        'enable_qty_increments',
        'qty_increments',
        ...self::USE_CONFIG,
    ];

    /**
     * Raw values, because the model's getters answer with the store configuration for a "Use Config" field.
     *
     * @param StockItemInterface $item
     * @return array<string, mixed> without the fields the item holds no value for
     */
    public static function of(StockItemInterface $item): array
    {
        $values = [];
        foreach (self::CODES as $code) {
            $value = match (true) {
                $item instanceof DataObject => $item->getData($code),
                $code === 'qty' => $item->getQty(),
                $code === 'is_in_stock' => $item->getIsInStock(),
                default => null,
            };
            if ($value !== null) {
                $values[$code] = is_bool($value) ? (int) $value : $value;
            }
        }

        return $values;
    }
}
