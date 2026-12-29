<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Stock;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;

/**
 * The one definition of "in stock" for merchandiser cards, shared by the cards
 * already in a category and the products offered by Add products.
 *
 * Reads the default stock row. A product with no row has no quantity and counts
 * as out of stock, and one whose stock is not managed is in stock whatever the
 * row says. {@see Salability} has the last word where MSI is installed.
 */
class StockColumns
{
    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * Adds the stock row's columns to the collection. A left join on the unique
     * (product, stock) key, so it neither drops nor duplicates a product.
     */
    public function join(Collection $collection): void
    {
        foreach (['qty', 'is_in_stock', 'manage_stock', 'use_config_manage_stock'] as $field) {
            $collection->joinField(
                $field,
                'cataloginventory_stock_item',
                $field,
                'product_id=entity_id',
                '{{table}}.stock_id=1',
                'left'
            );
        }
    }

    /**
     * @return array{qty: float|null, in_stock: bool}
     */
    public function read(DataObject $product): array
    {
        $qty = $product->getData('qty');

        $managed = $product->getData('use_config_manage_stock')
            ? $this->scopeConfig->isSetFlag('cataloginventory/item_options/manage_stock')
            : (bool) $product->getData('manage_stock');

        return [
            'qty' => $qty !== null ? (float) $qty : null,
            'in_stock' => $product->getData('is_in_stock') !== null
                && (!$managed || (bool) $product->getData('is_in_stock')),
        ];
    }
}
