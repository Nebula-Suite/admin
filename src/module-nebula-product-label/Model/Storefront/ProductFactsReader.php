<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model\Storefront;

use Magento\Catalog\Model\Product;

/**
 * Reads ProductFacts from fields a listing collection already loads: the news dates
 * (used_in_product_listing), price and final_price from the price index join, and is_salable from
 * the stock join. Only a product loaded without them, such as the product page's own, falls back to
 * the price and stock models.
 */
class ProductFactsReader
{
    /**
     * @param Product $product
     * @param string $today Y-m-d in store time
     * @return ProductFacts
     */
    public function read(Product $product, string $today): ProductFacts
    {
        $from = $this->day($product->getData('news_from_date'));
        $to = $this->day($product->getData('news_to_date'));
        $isNew = ($from !== null || $to !== null)
            && ($from === null || $from <= $today)
            && ($to === null || $to >= $today);

        $regular = $product->getData('price');
        $final = $product->getData('final_price');
        if ($final === null || $regular === null) {
            $priceInfo = $product->getPriceInfo();
            $regular = $priceInfo->getPrice('regular_price')->getAmount()->getBaseAmount();
            $final = $priceInfo->getPrice('final_price')->getAmount()->getBaseAmount();
        }

        $salable = $product->getData('is_salable');

        return new ProductFacts(
            $isNew,
            $to,
            (float) $regular,
            (float) $final,
            $salable === null ? (bool) $product->isSalable() : (bool) $salable
        );
    }

    /**
     * @param mixed $value
     * @return string|null
     */
    private function day(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : substr($value, 0, 10);
    }
}
