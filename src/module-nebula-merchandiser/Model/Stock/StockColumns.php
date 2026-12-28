<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Model\Stock;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\DataObject;

/**
 * The one definition of "in stock" for merchandiser cards, shared by the cards
 * already in a category and the products offered by Add products.
 *
 * Reads the default stock row. A product with no row has no quantity and counts
 * as out of stock, which is what the card badge says.
 */
class StockColumns
{
    /**
     * Adds `qty` and `is_in_stock` to the collection. A left join on the unique
     * (product, stock) key, so it neither drops nor duplicates a product.
     */
    public function join(Collection $collection): void
    {
        foreach (['qty', 'is_in_stock'] as $field) {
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

        return [
            'qty' => $qty !== null ? (float) $qty : null,
            'in_stock' => (bool) $product->getData('is_in_stock'),
        ];
    }
}
