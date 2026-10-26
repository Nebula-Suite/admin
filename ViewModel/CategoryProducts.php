<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Model\Category;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * ViewModel for the `category_products` snippet. Walks the category's
 * assigned products and builds a structured payload (id, sku, name,
 * price, thumbnail, position).
 */
class CategoryProducts implements ArgumentInterface
{
    public function __construct(
        private readonly ProductThumbnailResolver $thumbnailResolver
    ) {
    }

    /**
     * @return list<array{id: int, sku: string, name: string, price: float|null, thumbnail: string, position: int}>
     */
    public function getAssignedProducts(?Category $category): array
    {
        if ($category === null || !$category->getId()) {
            return [];
        }

        $collection = $category->getProductCollection();
        $collection->addAttributeToSelect(['name', 'sku', 'price', 'thumbnail']);
        $collection->setPageSize(100);

        $products = [];
        foreach ($collection as $product) {
            $products[] = [
                'id' => (int) $product->getId(),
                'sku' => (string) $product->getSku(),
                'name' => (string) $product->getName(),
                'price' => $product->getPrice() ? (float) $product->getPrice() : null,
                'thumbnail' => $this->thumbnailResolver->resolve($product),
                'position' => (int) $product->getData('cat_index_position'),
            ];
        }

        return $products;
    }

    /**
     * How many products are *actually* assigned to the category, read from the
     * admin assignment table (`catalog_category_product`) rather than the
     * storefront index, and unaffected by the page size above.
     *
     * The two numbers differ for two independent reasons, and the template
     * shows both so nobody mistakes the rendered page for the whole list:
     * {@see getAssignedProducts()} caps at 100 rows, and at store-view scope it
     * resolves through `catalog_category_product_index_store<n>`, which omits
     * disabled, out-of-stock and not-visible-individually products.
     */
    public function getAssignedCount(?Category $category): int
    {
        if ($category === null || !$category->getId()) {
            return 0;
        }

        return count($category->getProductsPosition());
    }
}
