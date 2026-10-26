<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate\Configure;

use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Store\Api\Data\StoreInterface;

/**
 * The option attributes of a configurable product and the combinations that exist, posted as `super_attribute`.
 */
class ConfigurableSection implements SectionInterface
{
    /**
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @return array<string, mixed>|null
     */
    public function describe(Product $product, StoreInterface $store): ?array
    {
        $type = $product->getTypeInstance();
        if (!$type instanceof Configurable) {
            return null;
        }

        $attributes = [];
        $codes = [];
        foreach ($type->getConfigurableAttributes($product) as $attribute) {
            $productAttribute = $attribute->getProductAttribute();
            if ($productAttribute === null) {
                continue;
            }
            $id = (int) $attribute->getAttributeId();
            $codes[$id] = (string) $productAttribute->getAttributeCode();
            $values = [];
            foreach ((array) $attribute->getOptions() as $option) {
                $values[] = [
                    'id' => (string) ($option['value_index'] ?? ''),
                    'label' => (string) ($option['store_label'] ?? $option['label'] ?? ''),
                ];
            }
            $attributes[] = [
                'id' => (string) $id,
                'label' => (string) ($attribute->getLabel() ?: $productAttribute->getStoreLabel((int) $store->getId())),
                'values' => $values,
            ];
        }

        $variants = [];
        foreach ($type->getUsedProducts($product) as $child) {
            if ((int) $child->getStatus() !== \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED) {
                continue;
            }
            $values = [];
            foreach ($codes as $id => $code) {
                $values[(string) $id] = (string) $child->getData($code);
            }
            $variants[] = ['values' => $values, 'salable' => (bool) $child->isSalable()];
        }

        return ['kind' => 'configurable', 'attributes' => $attributes, 'variants' => $variants];
    }
}
