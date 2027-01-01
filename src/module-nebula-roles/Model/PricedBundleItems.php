<?php

declare(strict_types=1);

namespace Nebula\Roles\Model;

use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

/**
 * The stored bundle items that have a price, read from the tables. Core's own lists leave out items by
 * website and by whether the product has required options.
 */
class PricedBundleItems
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool
    ) {
    }

    /**
     * @return array<int, int> option id by item id
     */
    public function get(Product $bundle): array
    {
        if ((int) $bundle->getData('price_type') === BundlePrice::PRICE_TYPE_DYNAMIC) {
            return [];
        }

        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                ['item' => $this->resource->getTableName('catalog_product_bundle_selection')],
                ['selection_id', 'option_id']
            )
            ->joinLeft(
                ['website' => $this->resource->getTableName('catalog_product_bundle_selection_price')],
                'website.selection_id = item.selection_id',
                []
            )
            ->where(
                'item.parent_product_id = ?',
                (int) $bundle->getData($this->metadataPool->getMetadata(ProductInterface::class)->getLinkField())
            )
            ->where('item.selection_price_value <> 0 OR website.selection_price_value <> 0');

        return array_map(intval(...), $connection->fetchPairs($select));
    }
}
