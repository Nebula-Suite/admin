<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\GroupedProduct\Model\Product\Type\Grouped;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The children of a grouped product for the "Grouped Products" section: every child whatever its status, in stored
 * order, with its default quantity.
 */
class GroupedProducts implements ArgumentInterface
{
    public function __construct(
        private readonly ProductThumbnailResolver $thumbnailResolver,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return string the admin's base currency symbol, the currency a product's price is stored in
     */
    public function getCurrencySymbol(): string
    {
        $currency = $this->storeManager->getStore(0)->getBaseCurrency();

        return (string) ($currency->getCurrencySymbol() ?: $currency->getCode());
    }

    /**
     * @param \Magento\Catalog\Model\Product|null $entity
     * @return list<array{id: int, sku: string, name: string, price: float|null, thumbnail: string, qty: float}>
     */
    public function getChildren(?Product $entity): array
    {
        $type = $entity?->getTypeInstance();
        if ($entity === null || !$entity->getId() || !$type instanceof Grouped) {
            return [];
        }

        // getAssociatedProducts() drops disabled children; the collection keeps them, so a save posts them back.
        $collection = $type->getAssociatedProductCollection($entity)
            ->addAttributeToSelect(['name', 'sku', 'price', 'thumbnail', 'small_image'])
            ->setPositionOrder();

        $children = [];
        foreach ($collection as $child) {
            $children[] = [
                'id' => (int) $child->getId(),
                'sku' => (string) $child->getSku(),
                'name' => (string) $child->getName(),
                'price' => $child->getPrice() !== null ? (float) $child->getPrice() : null,
                'thumbnail' => $this->thumbnailResolver->resolve($child),
                'qty' => (float) $child->getQty(),
            ];
        }

        return $children;
    }
}
