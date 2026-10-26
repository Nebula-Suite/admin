<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\Selection;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Store\Model\Store;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * Product selection source. Name/SKU filter, exclude, pagination, thumbnail.
 * The single home for the product picker query: the generic
 * `nebula/selection/search` endpoint and the legacy `nebula/grid/productSearch`
 * both delegate here.
 */
class ProductSource implements SelectionSourceInterface
{
    /**
     * @param \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $collectionFactory
     * @param \Magento\Catalog\Helper\Image $imageHelper
     * @param string[] $allowedTypes product types a search may return; empty allows every type
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly ImageHelper $imageHelper,
        private readonly array $allowedTypes = []
    ) {
    }

    public function getAclResource(): string
    {
        return 'Magento_Catalog::products';
    }

    /**
     * Hydrate rows for the given SKUs, so a stored SKU list can be shown as
     * named chips instead of raw SKUs. Keyed by sku (the rule picker's value).
     *
     * @param array<int, string|int> $values SKUs
     * @return array<int, array<string, mixed>>
     */
    public function resolve(array $values): array
    {
        $skus = array_values(array_filter(
            array_map(static fn ($v): string => trim((string) $v), $values),
            static fn (string $v): bool => $v !== ''
        ));
        if ($skus === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->setStoreId(Store::DEFAULT_STORE_ID);
        $collection->addAttributeToSelect(['name', 'sku', 'type_id']);
        $collection->addAttributeToFilter('sku', ['in' => $skus]);

        $rows = [];
        foreach ($collection as $product) {
            $rows[] = [
                'id' => (int) $product->getId(),
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'type_id' => $product->getTypeId(),
            ];
        }

        return $rows;
    }

    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId(Store::DEFAULT_STORE_ID);
        $collection->addAttributeToSelect(['name', 'sku', 'price', 'status', 'type_id', 'thumbnail']);
        $this->narrow($collection);

        // An empty (or 1-char) query browses; typing filters.
        if (strlen($query) >= 2) {
            $collection->addAttributeToFilter(
                [
                    ['attribute' => 'name', 'like' => '%' . $query . '%'],
                    ['attribute' => 'sku', 'like' => '%' . $query . '%'],
                ]
            );
        }

        // Exclude values may be product ids (relation pickers) or SKUs (the rule
        // SKU picker), so filter out both by id and by sku.
        $numericExclude = array_filter($exclude, static fn ($v): bool => is_numeric((string) $v));
        $skuExclude = array_values(array_filter(
            $exclude,
            static fn ($v): bool => (string) $v !== '' && !is_numeric((string) $v)
        ));
        if ($numericExclude !== []) {
            $collection->addFieldToFilter('entity_id', ['nin' => array_map('intval', $numericExclude)]);
        }
        if ($skuExclude !== []) {
            $collection->addAttributeToFilter('sku', ['nin' => $skuExclude]);
        }

        $collection->setPageSize($pageSize);
        $collection->setCurPage(max(1, $page));

        $items = [];
        foreach ($collection as $product) {
            $thumbUrl = '';
            try {
                $imgHelper = clone $this->imageHelper;
                $thumbUrl = (string) $imgHelper->init($product, 'product_listing_thumbnail')
                    ->setImageFile((string) $product->getThumbnail())
                    ->resize(80)
                    ->getUrl();
            } catch (\Throwable $e) {
                // A single missing/broken image must not blank the whole page.
                $thumbUrl = '';
            }

            $items[] = [
                'id' => (int) $product->getId(),
                'sku' => $product->getSku(),
                'name' => $product->getName(),
                'price' => $product->getPrice() ? (float) $product->getPrice() : null,
                'type_id' => $product->getTypeId(),
                'thumbnail' => $thumbUrl,
            ];
        }

        return $items;
    }

    /**
     * Limits a search to the products this picker may offer.
     *
     * @param \Magento\Catalog\Model\ResourceModel\Product\Collection $collection
     * @return void
     */
    protected function narrow(Collection $collection): void
    {
        if ($this->allowedTypes !== []) {
            $collection->addFieldToFilter('type_id', ['in' => $this->allowedTypes]);
        }
    }
}
