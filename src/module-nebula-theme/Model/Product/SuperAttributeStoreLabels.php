<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

/**
 * A configurable's attribute labels for one store view, read and written directly.
 *
 * Core's product save cannot hold a store-view label: a label that differs makes
 * `Product\SaveHandler` delete and recreate the option, and `saveLabel()` writes a new option's
 * label to store 0. So the store view's own row is kept here, beside core's save.
 */
class SuperAttributeStoreLabels
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool
    ) {
    }

    /**
     * @param ProductInterface $product
     * @param int $storeId
     * @return array<int, array{default: string, store: string|null}> keyed by EAV attribute id
     */
    public function forProduct(ProductInterface $product, int $storeId): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['sa' => $this->resource->getTableName('catalog_product_super_attribute')], ['attribute_id'])
            ->joinLeft(
                ['def' => $this->resource->getTableName('catalog_product_super_attribute_label')],
                'def.product_super_attribute_id = sa.product_super_attribute_id AND def.store_id = 0',
                ['default' => 'value']
            )
            ->joinLeft(
                ['st' => $this->resource->getTableName('catalog_product_super_attribute_label')],
                $connection->quoteInto(
                    'st.product_super_attribute_id = sa.product_super_attribute_id AND st.store_id = ? AND st.use_default = 0',
                    $storeId
                ),
                ['store' => 'value']
            )
            ->where('sa.product_id = ?', $this->linkId($product));

        $labels = [];
        foreach ($connection->fetchAll($select) as $row) {
            $labels[(int) $row['attribute_id']] = [
                'default' => (string) $row['default'],
                'store' => $row['store'] === null ? null : (string) $row['store'],
            ];
        }

        return $labels;
    }

    /**
     * Set or clear one store view's label; null means the store view follows the default.
     *
     * @param ProductInterface $product
     * @param int $attributeId EAV attribute id
     * @param int $storeId
     * @param string|null $label
     * @return void
     */
    public function save(ProductInterface $product, int $attributeId, int $storeId, ?string $label): void
    {
        if ($storeId === 0) {
            return;
        }

        $connection = $this->resource->getConnection();
        $superId = $connection->fetchOne(
            $connection->select()
                ->from($this->resource->getTableName('catalog_product_super_attribute'), ['product_super_attribute_id'])
                ->where('product_id = ?', $this->linkId($product))
                ->where('attribute_id = ?', $attributeId)
        );
        if (!$superId) {
            return;
        }

        $table = $this->resource->getTableName('catalog_product_super_attribute_label');
        if ($label === null) {
            $connection->delete($table, ['product_super_attribute_id = ?' => (int) $superId, 'store_id = ?' => $storeId]);
            return;
        }

        $connection->insertOnDuplicate(
            $table,
            ['product_super_attribute_id' => (int) $superId, 'store_id' => $storeId, 'use_default' => 0, 'value' => $label],
            ['value', 'use_default']
        );
    }

    /**
     * @param ProductInterface $product
     * @return int
     */
    private function linkId(ProductInterface $product): int
    {
        $field = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();

        return (int) $product->getData($field);
    }
}
