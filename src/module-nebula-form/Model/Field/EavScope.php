<?php

declare(strict_types=1);

namespace Nebula\Form\Model\Field;

use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\DataObject;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Where a product field's value lives, as core's product form shows it: the
 * [GLOBAL] / [WEBSITE] / [STORE VIEW] label, and whether a store view inherits
 * the default value (the "Use Default Value" checkbox).
 *
 * The scope label is product only. The category form has the checkbox but no
 * label, and core gives no checkbox to the attributes with a "Use Config
 * Settings" one of their own.
 */
class EavScope
{
    private const PRODUCT = 'catalog_product';
    private const CATEGORY = 'catalog_category';
    private const CATEGORY_USE_CONFIG = ['available_sort_by', 'default_sort_by', 'filter_price_range'];

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeOverriddenValue $scopeOverriddenValue
    ) {
    }

    /**
     * The scope label core prints beside a field's label.
     *
     * @param string $entityType
     * @param AbstractAttribute $attribute
     * @return string Empty where core prints none.
     */
    public function label(string $entityType, AbstractAttribute $attribute): string
    {
        if (
            $entityType !== self::PRODUCT
            || !$attribute instanceof ProductAttributeInterface
            || $this->storeManager->isSingleStoreMode()
        ) {
            return '';
        }

        return match ($attribute->getScope()) {
            ProductAttributeInterface::SCOPE_GLOBAL_TEXT => (string) __('[GLOBAL]'),
            ProductAttributeInterface::SCOPE_WEBSITE_TEXT => (string) __('[WEBSITE]'),
            ProductAttributeInterface::SCOPE_STORE_TEXT => (string) __('[STORE VIEW]'),
            default => '',
        };
    }

    /**
     * Whether the field inherits its default value at this store view.
     *
     * @param string $entityType
     * @param DataObject|null $entity
     * @param AbstractAttribute $attribute
     * @return bool|null Null where core offers no checkbox: the default scope, a
     *                   new product, a global or locked attribute.
     */
    public function inheritsDefault(string $entityType, ?DataObject $entity, AbstractAttribute $attribute): ?bool
    {
        if (
            !$entity instanceof Product && !$entity instanceof Category
            || !$attribute instanceof ProductAttributeInterface
            || !in_array($entityType, [self::PRODUCT, self::CATEGORY], true)
            || !$entity->getId()
            || (int) $entity->getStoreId() === Store::DEFAULT_STORE_ID
            || $attribute->getScope() === ProductAttributeInterface::SCOPE_GLOBAL_TEXT
        ) {
            return null;
        }

        $code = (string) $attribute->getAttributeCode();
        if ($entity instanceof Category) {
            if (in_array($code, self::CATEGORY_USE_CONFIG, true)) {
                return null;
            }
        } elseif ($entity->isLockedAttribute($code)) {
            return null;
        }

        return !$this->scopeOverriddenValue->containsValue(
            $entity instanceof Category ? CategoryInterface::class : ProductInterface::class,
            $entity,
            $code,
            $entity->getStoreId()
        );
    }
}
