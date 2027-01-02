<?php

declare(strict_types=1);

namespace Nebula\Roles\Model\Import;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Product values stored for store views, and the store views an import row writes an attribute to.
 *
 * Read from the tables, because getAttributeRawValue() loses attributes when it is asked for several at a store view.
 */
class StoreViewValues
{
    public function __construct(
        private readonly ProductResource $productResource,
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param array<int, string> $codes
     * @return array<string, array<int, mixed>> value by attribute code and store view, without the default values
     */
    public function get(int $linkId, array $codes): array
    {
        $tables = [];
        foreach ($codes as $code) {
            $attribute = $this->productResource->getAttribute($code);
            if ($attribute && !$attribute->isStatic() && $this->scopeOf($code) !== ScopedAttributeInterface::SCOPE_GLOBAL) {
                $tables[$attribute->getBackendTable()][(int) $attribute->getId()] = $code;
            }
        }

        $connection = $this->resource->getConnection();
        $linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        $values = [];

        foreach ($tables as $table => $codeById) {
            $rows = $connection->fetchAll(
                $connection->select()
                    ->from($table, ['attribute_id', 'store_id', 'value'])
                    ->where($linkField . ' = ?', $linkId)
                    ->where('store_id <> 0')
                    ->where('attribute_id IN (?)', array_keys($codeById), \Zend_Db::INT_TYPE)
            );
            foreach ($rows as $row) {
                $values[$codeById[(int) $row['attribute_id']]][(int) $row['store_id']] = $row['value'];
            }
        }

        return $values;
    }

    /**
     * @param string $storeCode store view of the row, empty for the default values
     * @return array<int, int> ids of the store views whose value the row sets, 0 for the default value
     */
    public function writtenBy(string $storeCode, string $attributeCode): array
    {
        $scope = $storeCode === '' ? ScopedAttributeInterface::SCOPE_GLOBAL : $this->scopeOf($attributeCode);

        if ($scope === ScopedAttributeInterface::SCOPE_GLOBAL) {
            return [0];
        }

        /** @var \Magento\Store\Model\Store $store */
        $store = $this->storeManager->getStore($storeCode);

        return $scope === ScopedAttributeInterface::SCOPE_WEBSITE
            ? array_values(array_map(intval(...), $store->getWebsite()->getStoreIds()))
            : [(int) $store->getId()];
    }

    private function scopeOf(string $attributeCode): int
    {
        $attribute = $this->productResource->getAttribute($attributeCode);

        // Stock fields are no attributes and have one value.
        return $attribute instanceof ScopedAttributeInterface
            ? (int) $attribute->getIsGlobal()
            : ScopedAttributeInterface::SCOPE_GLOBAL;
    }
}
