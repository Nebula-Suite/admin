<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Product\SaveGuard;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http;

/**
 * Keeps a configurable product's option attributes and children when the configurable section did not send them.
 *
 * Core's configurable plugin turns a missing `configurable_attributes_data` into an empty option list, and its save
 * handler deletes every option attribute when handed an empty list rather than none.
 */
class ConfigurableAttributes implements SectionPreserverInterface
{
    /**
     * @param \Magento\Catalog\Api\Data\ProductInterface $stored
     * @param \Magento\Framework\App\Request\Http $request
     * @return void
     */
    public function preserve(ProductInterface $stored, Http $request): void
    {
        // The type instance's methods take the model, not the interface the repository promises.
        if (!$stored instanceof Product || $stored->getTypeId() !== Configurable::TYPE_CODE) {
            return;
        }
        $typeInstance = $stored->getTypeInstance();
        if (!$typeInstance instanceof Configurable) {
            return;
        }

        $product = (array) ($request->getPost('product') ?? []);
        if (!array_key_exists('configurable_attributes_data', $product)) {
            $product['configurable_attributes_data'] = $this->attributesData($typeInstance, $stored);
            $request->setPostValue('product', $product);
        }

        if ($request->getPost('associated_product_ids_serialized') === null) {
            $ids = array_map('intval', array_values($typeInstance->getUsedProductIds($stored)));
            $request->setPostValue('associated_product_ids_serialized', json_encode($ids));
        }

        if ($request->getPost('attributes') === null) {
            $request->setPostValue('attributes', array_keys($product['configurable_attributes_data']
                ?? $this->attributesData($typeInstance, $stored)));
        }
    }

    /**
     * @param \Magento\ConfigurableProduct\Model\Product\Type\Configurable $typeInstance
     * @param \Magento\Catalog\Model\Product $stored
     * @return array<int|string, array<string, mixed>> keyed by attribute id, in the shape core's form posts
     */
    private function attributesData(Configurable $typeInstance, Product $stored): array
    {
        $data = [];
        foreach ($typeInstance->getConfigurableAttributesAsArray($stored) as $attribute) {
            $data[$attribute['attribute_id']] = [
                'attribute_id' => $attribute['attribute_id'],
                'code' => $attribute['attribute_code'],
                'label' => $attribute['label'],
                'position' => $attribute['position'],
                'values' => array_map(
                    static fn (array $value) => ['value_index' => $value['value_index']],
                    array_values((array) ($attribute['values'] ?? []))
                ),
            ];
        }

        return $data;
    }
}
