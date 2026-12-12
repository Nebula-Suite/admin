<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Model\Bundle\OptionContent;

/**
 * Data for the bundle builder: the stored options and their products, with what a merchant needs to judge each
 * product at a glance (catalog price, stock, enabled).
 */
class BundleOptions implements ArgumentInterface
{
    /** Core's `price_type` value for a bundle whose price is the sum of its products. */
    private const PRICE_DYNAMIC = 0;

    /** The storefront module that renders the option views; without it every option shows as cards. */
    private const VIEWS_MODULE = 'Nebula_StorefrontPro';

    public function __construct(
        private readonly ProductThumbnailResolver $thumbnailResolver,
        private readonly StockRegistryInterface $stockRegistry,
        private readonly StoreManagerInterface $storeManager,
        private readonly OptionContent $optionContent,
        private readonly ModuleManager $moduleManager
    ) {
    }

    /**
     * @param \Magento\Catalog\Model\Product $entity
     * @return list<array<string, mixed>>
     */
    public function getExistingOptions(Product $entity): array
    {
        if (!$entity->getId()) {
            return [];
        }

        $typeInstance = $entity->getTypeInstance();
        $optionsCollection = $typeInstance->getOptionsCollection($entity);
        $selectionsCollection = $typeInstance->getSelectionsCollection(
            $typeInstance->getOptionsIds($entity),
            $entity
        );

        $storeId = (int) $entity->getStoreId();
        $content = $this->optionContent->read($optionsCollection->getColumnValues('option_id'), $storeId);

        $existing = [];
        foreach ($optionsCollection as $option) {
            $own = $content[(int) $option->getOptionId()] ?? null;
            $optData = [
                'option_id' => $option->getOptionId(),
                'title' => $option->getTitle(),
                'type' => $option->getType(),
                'required' => (bool) $option->getRequired(),
                'position' => (int) $option->getPosition(),
                'description' => $own['own_description'] ?? '',
                'default_description' => $storeId !== 0 ? ($own['default_description'] ?? '') : '',
                'image' => $own['image'] ?? '',
                'image_url' => $own['image_url'] ?? '',
                'view' => ($own['view'] ?? '') !== '' ? $own['view'] : 'auto',
                'selections' => [],
            ];

            foreach ($selectionsCollection as $selection) {
                if ($selection->getOptionId() != $option->getOptionId()) {
                    continue;
                }
                $optData['selections'][] = [
                    'selection_id' => $selection->getSelectionId(),
                    'product_id' => (int) $selection->getProductId(),
                    'name' => $selection->getName(),
                    'sku' => $selection->getSku(),
                    'price' => (float) $selection->getSelectionPriceValue(),
                    'price_type' => (int) $selection->getSelectionPriceType(),
                    'qty' => (float) $selection->getSelectionQty(),
                    'is_default' => (bool) $selection->getIsDefault(),
                    'can_change_qty' => (bool) $selection->getSelectionCanChangeQty(),
                    'position' => (int) $selection->getPosition(),
                    'thumbnail' => $this->thumbnailResolver->resolve($selection, 80),
                ] + $this->productFacts((int) $selection->getProductId(), $selection);
            }

            usort($optData['selections'], static fn (array $a, array $b) => $a['position'] <=> $b['position']);
            $existing[] = $optData;
        }

        usort($existing, static fn (array $a, array $b) => $a['position'] <=> $b['position']);

        return $existing;
    }

    /**
     * @param \Magento\Catalog\Model\Product $entity
     * @return bool true when the bundle's price is the sum of its products, so per-product prices do not apply
     */
    public function isDynamicPrice(Product $entity): bool
    {
        return $entity->getData('price_type') === null
            || (int) $entity->getData('price_type') === self::PRICE_DYNAMIC;
    }

    /**
     * @return bool true when the storefront can render a per option view, so the builder offers the choice
     */
    public function hasOptionViews(): bool
    {
        return $this->moduleManager->isEnabled(self::VIEWS_MODULE);
    }

    /**
     * @return string the admin's base currency symbol, the currency prices are stored in
     */
    public function getCurrencySymbol(): string
    {
        $currency = $this->storeManager->getStore(0)->getBaseCurrency();

        return (string) ($currency->getCurrencySymbol() ?: $currency->getCode());
    }

    /**
     * @param int $productId
     * @param \Magento\Catalog\Model\Product $product
     * @return array{catalog_price: float, stock_qty: float, in_stock: bool, enabled: bool}
     */
    private function productFacts(int $productId, Product $product): array
    {
        $stock = $this->stockRegistry->getStockItem($productId);

        return [
            'catalog_price' => (float) $product->getPrice(),
            'stock_qty' => (float) $stock->getQty(),
            'in_stock' => (bool) $stock->getIsInStock(),
            'enabled' => (int) $product->getStatus() !== Status::STATUS_DISABLED,
        ];
    }
}
