<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate\Configure;

use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Model\Product;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Api\Data\StoreInterface;

/**
 * The options of a bundle with their selections, posted as `bundle_option` and `bundle_option_qty`.
 */
class BundleSection implements SectionInterface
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
        $priceModel = $product->getPriceModel();
        if (!$type instanceof BundleType || !$priceModel instanceof BundlePrice) {
            return null;
        }

        $selectionsByOption = [];
        $selections = $type->getSelectionsCollection($type->getOptionsIds($product), $product);
        foreach ($selections as $selection) {
            $selectionsByOption[(int) $selection->getOptionId()][] = [
                'id' => (string) $selection->getSelectionId(),
                'name' => (string) $selection->getName(),
                'sku' => (string) $selection->getSku(),
                'price' => $this->priceCurrency->format(
                    (float) $priceModel->getSelectionFinalTotalPrice($product, $selection, 1, 1),
                    false,
                    2,
                    (int) $store->getId()
                ),
                'qty' => (float) $selection->getSelectionQty(),
                'canChangeQty' => (bool) $selection->getSelectionCanChangeQty(),
                'isDefault' => (bool) $selection->getIsDefault(),
                'salable' => (bool) $selection->isSalable(),
            ];
        }

        $options = [];
        foreach ($type->getOptionsCollection($product) as $option) {
            $options[] = [
                'id' => (string) $option->getOptionId(),
                'title' => (string) ($option->getTitle() ?: $option->getDefaultTitle()),
                'input' => (string) $option->getType(),
                'required' => (bool) $option->getRequired(),
                'selections' => $selectionsByOption[(int) $option->getOptionId()] ?? [],
            ];
        }

        return ['kind' => 'bundle', 'options' => $options];
    }
}
