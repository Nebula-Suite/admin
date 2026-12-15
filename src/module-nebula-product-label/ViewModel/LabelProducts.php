<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\ViewModel;

use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\Store;

/**
 * Turns a label's product ids into the rows the selection picker shows.
 *
 * The catalog_product source resolves by SKU, and this field stores ids because a manual label is a
 * relation with a foreign key: a deleted product drops out of the label by itself.
 */
class LabelProducts implements ArgumentInterface
{
    public function __construct(private readonly CollectionFactory $collectionFactory)
    {
    }

    /**
     * @param mixed $productIds
     * @return array<int, array{id: int, sku: string, name: string, type_id: string}>
     */
    public function rows(mixed $productIds): array
    {
        $ids = is_array($productIds)
            ? array_values(array_filter(array_map('intval', $productIds), static fn (int $id): bool => $id > 0))
            : [];
        if ($ids === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->setStoreId(Store::DEFAULT_STORE_ID);
        $collection->addAttributeToSelect(['name', 'sku', 'type_id']);
        $collection->addFieldToFilter('entity_id', ['in' => $ids]);

        $rows = [];
        foreach ($collection as $product) {
            $rows[] = [
                'id' => (int) $product->getId(),
                'sku' => (string) $product->getSku(),
                'name' => (string) $product->getName(),
                'type_id' => (string) $product->getTypeId(),
            ];
        }

        return $rows;
    }
}
