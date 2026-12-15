<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate\Configure;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;

/**
 * Describes what the order-create Configure dialog asks for each product, one entry per product the admin staged.
 * A product with no sections goes on the order as it is.
 */
class ProductConfiguration
{
    /**
     * @param \Magento\Catalog\Api\ProductRepositoryInterface $productRepository
     * @param array<string, \Nebula\Theme\Model\OrderCreate\Configure\SectionInterface> $sections in dialog order
     */
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly array $sections = []
    ) {
    }

    /**
     * @param int[] $productIds
     * @param \Magento\Store\Api\Data\StoreInterface $store the quote's store
     * @return list<array{id: string, name: string, sku: string, type: string, sections: list<array<string, mixed>>}>
     */
    public function describe(array $productIds, StoreInterface $store): array
    {
        $products = [];
        foreach (array_unique(array_map('intval', $productIds)) as $productId) {
            try {
                $product = $this->productRepository->getById($productId, false, (int) $store->getId());
            } catch (NoSuchEntityException) {
                continue;
            }
            if (!$product instanceof Product) {
                continue;
            }

            $sections = [];
            foreach ($this->sections as $section) {
                $described = $section->describe($product, $store);
                if ($described !== null) {
                    $sections[] = $described;
                }
            }
            $products[] = [
                'id' => (string) $product->getId(),
                'name' => (string) $product->getName(),
                'sku' => (string) $product->getSku(),
                'type' => (string) $product->getTypeId(),
                'sections' => $sections,
            ];
        }

        return $products;
    }
}
