<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Controller\Adminhtml\Product\Initialization\Helper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Form\Model\Field\FieldAclGuard;

/**
 * Limits what a restricted role may post as the attributes of a variation.
 *
 * Core merges them into the variation's product data, so anything but the value of an attribute a product
 * can be configured by would get past the price and inventory checks.
 */
class ProtectVariationAttributes
{
    public function __construct(
        private readonly FieldAclGuard $guard,
        private readonly Configurable $configurableType,
        private readonly EavConfig $eavConfig,
        private readonly RequestInterface $request
    ) {
    }

    /**
     * @param Helper $subject
     * @param Product $product
     * @return null
     * @throws AuthorizationException
     */
    public function beforeInitialize(Helper $subject, Product $product): ?array
    {
        if ($this->guard->getUneditableAttributes() === []) {
            return null;
        }

        $rows = json_decode((string) $this->request->getParam('configurable-matrix-serialized', '[]'), true);

        foreach (is_array($rows) ? $rows : [] as $row) {
            $attributes = json_decode((string) ($row['configurable_attribute'] ?? ''), true);

            foreach (array_keys(is_array($attributes) ? $attributes : []) as $code) {
                if (!$this->isVariationAttribute((string) $code)) {
                    throw new AuthorizationException(
                        __('Not enough permissions to edit the product field "%1".', (string) $code)
                    );
                }
            }
        }

        return null;
    }

    private function isVariationAttribute(string $code): bool
    {
        if (!$this->guard->isEditable($code)) {
            return false;
        }

        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $code);

        return $attribute instanceof Attribute
            && $attribute->getAttributeId()
            && $this->configurableType->canUseAttribute($attribute);
    }
}
