<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\Selection;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Store\Model\Store;
use Nebula\Component\Api\V1\JumpSourceInterface;
use Nebula\Component\Api\V1\SelectionSourceInterface;

/**
 * Product selection source. Name/SKU filter, exclude, pagination, thumbnail.
 * The single home for the product picker query: the generic
 * `nebula/selection/search` endpoint and the legacy `nebula/grid/productSearch`
 * both delegate here.
 *
 * Rows carry `url`, `meta` and `ref`, which is what puts them in the Cmd-K palette: a row there opens
 * the product's edit page and is qualified by its SKU, so two products sharing a name stay apart.
 * `ref` is the SKU because that is what {@see self::resolve()} takes, so a palette recent can be
 * looked up again. A picker ignores all three keys.
 */
class ProductSource implements SelectionSourceInterface, JumpSourceInterface
{
    private const ATTRIBUTES = ['name', 'sku', 'price', 'status', 'type_id', 'thumbnail'];

    /**
     * @param \Magento\Catalog\Model\ResourceModel\Product\CollectionFactory $collectionFactory
     * @param \Magento\Catalog\Helper\Image $imageHelper
     * @param \Magento\Backend\Model\UrlInterface $urlBuilder
     * @param string[] $allowedTypes product types a search may return; empty allows every type
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly ImageHelper $imageHelper,
        private readonly UrlInterface $urlBuilder,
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

        return $this->lookup('sku', ['in' => $skus]);
    }

    /**
     * The product a pasted edit URL points at. `resolve()` takes SKUs, so the id needs its own way in.
     *
     * @param int $id product entity id
     * @return array<int, array<string, mixed>>
     */
    public function findById(int $id): array
    {
        return $id > 0 ? $this->lookup('entity_id', $id) : [];
    }

    /**
     * The product whose SKU is exactly the term.
     *
     * @param string $term
     * @return array<int, array<string, mixed>>
     */
    public function findByNumber(string $term): array
    {
        $term = trim($term);

        return $term !== '' ? $this->lookup('sku', $term) : [];
    }

    public function search(string $query, int $page, int $pageSize, array $exclude): array
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId(Store::DEFAULT_STORE_ID);
        $collection->addAttributeToSelect(self::ATTRIBUTES);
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
            $items[] = $this->row($product);
        }

        return $items;
    }

    /**
     * Named rows for the products matching one attribute condition.
     *
     * @param string $attribute
     * @param mixed $condition
     * @return array<int, array<string, mixed>>
     */
    private function lookup(string $attribute, mixed $condition): array
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId(Store::DEFAULT_STORE_ID);
        $collection->addAttributeToSelect(self::ATTRIBUTES);
        $collection->addAttributeToFilter($attribute, $condition);

        $rows = [];
        foreach ($collection as $product) {
            $rows[] = $this->row($product);
        }

        return $rows;
    }

    /**
     * One row, the same shape whether it came from a search or from a stored value.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return array<string, mixed>
     */
    private function row($product): array
    {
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

        return [
            'id' => (int) $product->getId(),
            'sku' => $product->getSku(),
            'name' => $product->getName(),
            'price' => $product->getPrice() ? (float) $product->getPrice() : null,
            'type_id' => $product->getTypeId(),
            'thumbnail' => $thumbUrl,
        ] + $this->paletteKeys($product);
    }

    /**
     * The keys the Cmd-K palette reads from a row.
     *
     * @param \Magento\Catalog\Model\Product $product
     * @return array{meta: string, ref: string, url: string}
     */
    private function paletteKeys($product): array
    {
        return [
            'meta' => (string) $product->getSku(),
            'ref' => (string) $product->getSku(),
            'url' => $this->urlBuilder->getUrl('catalog/product/edit', ['id' => (int) $product->getId()]),
        ];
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
