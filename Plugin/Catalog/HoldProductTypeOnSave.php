<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Catalog;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\TypeTransitionManager;
use Nebula\Theme\Model\Product\SaveGuard\HeldTypes;

/**
 * Skips core's type transition for a product whose type the save guard is holding.
 */
class HoldProductTypeOnSave
{
    public function __construct(
        private readonly HeldTypes $heldTypes
    ) {
    }

    /**
     * @param \Magento\Catalog\Model\Product\TypeTransitionManager $subject
     * @param callable $proceed
     * @param \Magento\Catalog\Model\Product $product
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundProcessProduct(TypeTransitionManager $subject, callable $proceed, Product $product): void
    {
        $held = $this->heldTypes->get((int) $product->getId());
        if ($held === null) {
            $proceed($product);
            return;
        }

        $product->setTypeId($held);
    }
}
