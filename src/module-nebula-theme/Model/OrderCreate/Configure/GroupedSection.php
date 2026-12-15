<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate\Configure;

use Magento\Catalog\Model\Product;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Store\Api\Data\StoreInterface;

/**
 * The children of a grouped product with the quantity pre-filled for each, posted as `super_group`.
 */
class GroupedSection implements SectionInterface
{
    /**
     * @param \Magento\Framework\Pricing\PriceCurrencyInterface $priceCurrency
     */
    public function __construct(private readonly PriceCurrencyInterface $priceCurrency)
    {
    }

    /**
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @return array<string, mixed>|null
     */
    public function describe(Product $product, StoreInterface $store): ?array
    {
        $type = $product->getTypeInstance();
        if (!$type instanceof Grouped) {
            return null;
        }

        $children = [];
        foreach ($type->getAssociatedProducts($product) as $child) {
            $children[] = [
                'id' => (string) $child->getId(),
                'name' => (string) $child->getName(),
                'sku' => (string) $child->getSku(),
                'price' => $this->priceCurrency->format((float) $child->getFinalPrice(), false, 2, (int) $store->getId()),
                'qty' => (float) $child->getQty(),
                'salable' => (bool) $child->isSalable(),
            ];
        }

        return ['kind' => 'grouped', 'children' => $children];
    }
}
