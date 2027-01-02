<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Bundle\Api\Data\OptionInterface;
use Magento\Bundle\Api\ProductOptionManagementInterface;
use Magento\Framework\Exception\AuthorizationException;
use Nebula\Roles\Model\BundleItemPriceCheck;

/**
 * Asks for the price permission when one bundle option is saved on its own, with the items in it.
 */
class ProtectBundleOptionPrices
{
    public function __construct(
        private readonly BundleItemPriceCheck $check
    ) {
    }

    /**
     * Core keeps the stored items that are left out here, so only the ones sent are compared.
     *
     * @return null
     * @throws AuthorizationException
     */
    public function beforeSave(ProductOptionManagementInterface $subject, OptionInterface $option): ?array
    {
        $this->check->assertUnchanged((string) $option->getSku(), $option->getProductLinks() ?? []);

        return null;
    }
}
