<?php

declare(strict_types=1);

namespace Nebula\Roles\Plugin;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Copier;

/**
 * Save & Duplicate copies the product as the form left it, which is without tier prices when the save
 * did not touch them.
 */
class KeepTierPricesOnDuplicate
{
    /**
     * @return null
     */
    public function beforeCopy(Copier $subject, Product $product): ?array
    {
        if (!$product->hasData('tier_price')) {
            $product->getResource()->getAttribute('tier_price')->getBackend()->afterLoad($product);
        }

        return null;
    }
}
