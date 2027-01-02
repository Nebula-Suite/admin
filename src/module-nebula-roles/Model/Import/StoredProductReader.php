<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Nebula\Roles\Model\PriceRows;
use Nebula\Roles\Model\StockValues;

/**
 * Reads what a product holds of the values a role may not change.
 */
class StoredProductReader
{
    public function __construct(
        private readonly ProductResource $productResource,
        private readonly StockRegistryInterface $stockRegistry,
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool,
        private readonly StoreViewValues $storeViewValues,
        private readonly PriceColumns $priceColumns
    ) {
    }

    /**
     * @param array<int, string> $codes product attributes and stock fields
     * @param bool $withPriceRows whether to find out if the product has prices that are no attributes
     * @return StoredProduct|null null when the product does not exist yet
     */
    public function read(string $sku, array $codes, bool $withPriceRows): ?StoredProduct
    {
        $id = (int) $this->productResource->getIdBySku($sku);

        if ($id === 0) {
            return null;
        }

        $connection = $this->resource->getConnection();
        /** @var array<string, string> $entity */
        $entity = $connection->fetchRow(
            $connection->select()
                ->from($this->resource->getTableName('catalog_product_entity'), [
                    'link_id' => $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField(),
                    'type_id',
                ])
                ->where('entity_id = ?', $id)
        );

        $stock = array_intersect($codes, StockValues::CODES);
        $attributes = array_values(array_diff($codes, $stock));
        // With the SKU, because core answers a single stored value without its attribute code.
        $raw = $this->productResource->getAttributeRawValue($id, ['sku', ...$attributes, ...PriceRows::PRICE_MODES], 0);
        $values = is_array($raw) ? $raw : [];

        if ($stock !== []) {
            $values += StockValues::of($this->stockRegistry->getStockItemBySku($sku));
        }

        $linkId = (int) $entity['link_id'];

        return new StoredProduct(
            $linkId,
            (string) $entity['type_id'],
            $values,
            $this->storeViewValues->get($linkId, $attributes),
            $values['price_type'] ?? null,
            $values['links_purchased_separately'] ?? null,
            $withPriceRows && $this->priceColumns->hasPriceRows($linkId)
        );
    }
}
