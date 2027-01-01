<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Bundle\Api\Data\LinkInterface;
use Magento\Bundle\Api\Data\OptionInterface;
use Magento\Bundle\Api\ProductLinkManagementInterface;
use Magento\Bundle\Api\ProductOptionRepositoryInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Roles\Model\BundleItemPriceCheck;

/**
 * Asks for the price permission when one bundle item is added, saved or removed on its own, or
 * removed with its option.
 */
class ProtectBundleItemPrices
{
    public function __construct(
        private readonly BundleItemPriceCheck $check
    ) {
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeAddChildByProductSku(
        ProductLinkManagementInterface $subject,
        mixed $sku,
        mixed $optionId,
        LinkInterface $linkedProduct
    ): ?array {
        $this->check->assertUnchanged((string) $sku, [$linkedProduct]);

        return null;
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeSaveChild(
        ProductLinkManagementInterface $subject,
        mixed $sku,
        LinkInterface $linkedProduct
    ): ?array {
        $this->check->assertUnchanged((string) $sku, [$linkedProduct]);

        return null;
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeRemoveChild(
        ProductLinkManagementInterface $subject,
        mixed $sku,
        mixed $optionId,
        mixed $childSku
    ): ?array {
        $this->check->assertItemRemovable((string) $sku, (int) $optionId, (string) $childSku);

        return null;
    }

    /**
     * @return null
     * @throws AuthorizationException
     */
    public function beforeDelete(ProductOptionRepositoryInterface $subject, OptionInterface $option): ?array
    {
        $this->check->assertOptionRemovable((string) $option->getSku(), (int) $option->getOptionId());

        return null;
    }
}
