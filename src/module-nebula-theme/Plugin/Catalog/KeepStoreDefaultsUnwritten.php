<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Catalog;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper\AttributeFilter;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\Store;

/**
 * An attribute left on "Use Default Value" at a store view writes no store row from the Nebula form.
 *
 * Core turns such a value into `false`, which deletes the store row, except for a system varchar, text or datetime
 * with a default value (`options_container`), which it sets to that default. That writes a store row equal to the
 * default, which then shadows any later change to it. Only Nebula's form is touched (it posts `nebula_form_id`),
 * so core's form, the API and imports keep core's rules.
 *
 * Role labels are never posted: the product loaded at the store view carries the inherited label, and the EAV
 * save inserts it as the store's own copy. An inherited one is set to `false` here, so nothing is written; the
 * gallery handler still writes a label the merchant changed.
 */
class KeepStoreDefaultsUnwritten
{
    private const REMOVABLE_TYPES = ['varchar', 'text', 'datetime'];

    private const ROLE_LABELS = ['image_label', 'small_image_label', 'thumbnail_label', 'swatch_image_label'];

    /**
     * @param \Magento\Framework\App\RequestInterface $request
     * @param \Magento\Catalog\Model\Attribute\ScopeOverriddenValue $scopeOverriddenValue
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly ScopeOverriddenValue $scopeOverriddenValue
    ) {
    }

    /**
     * @param \Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper\AttributeFilter $subject
     * @param array<string, mixed> $result the product data core will set
     * @param \Magento\Catalog\Model\Product $product
     * @param array<string, mixed> $productData
     * @param array<string, mixed> $useDefaults
     * @return array<string, mixed>
     */
    public function afterPrepareProductAttributes(
        AttributeFilter $subject,
        array $result,
        Product $product,
        array $productData,
        array $useDefaults
    ): array {
        if ($this->request->getParam('nebula_form_id') === null) {
            return $result;
        }

        $attributes = $product->getAttributes();
        foreach ($useDefaults as $code => $useDefault) {
            if ($useDefault !== '1' || !array_key_exists($code, $result) || !isset($attributes[$code])) {
                continue;
            }
            if (in_array($attributes[$code]->getBackendType(), self::REMOVABLE_TYPES, true)) {
                $result[$code] = false;
            }
        }

        $storeId = (int) $product->getStoreId();
        if ($storeId === Store::DEFAULT_STORE_ID) {
            return $result;
        }
        foreach (self::ROLE_LABELS as $code) {
            if (
                isset($attributes[$code]) && !array_key_exists($code, $productData)
                && !$this->scopeOverriddenValue->containsValue(ProductInterface::class, $product, $code, $storeId)
            ) {
                $result[$code] = false;
            }
        }

        return $result;
    }
}
