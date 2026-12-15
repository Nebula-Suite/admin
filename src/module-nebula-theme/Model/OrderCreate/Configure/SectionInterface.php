<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate\Configure;

use Magento\Catalog\Model\Product;
use Magento\Store\Api\Data\StoreInterface;

/**
 * One part of the order-create Configure dialog: what the admin must or may choose for a product before it goes on
 * the order. Each section posts core's own add-to-cart fields, so the quote reads them as it reads a storefront add.
 *
 * Register a section in the `sections` argument of {@see ProductConfiguration}; a third-party product type adds its
 * own the same way.
 */
interface SectionInterface
{
    /**
     * @param \Magento\Catalog\Model\Product $product loaded in the quote's store
     * @param \Magento\Store\Api\Data\StoreInterface $store the quote's store, for prices
     * @return array<string, mixed>|null the section, with a `kind` naming its renderer; null when it does not apply
     */
    public function describe(Product $product, StoreInterface $store): ?array;
}
