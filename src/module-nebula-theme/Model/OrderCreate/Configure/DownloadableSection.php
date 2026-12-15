<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\OrderCreate\Configure;

use Magento\Catalog\Model\Product;
use Magento\Downloadable\Model\Product\Type as DownloadableType;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Store\Api\Data\StoreInterface;

/**
 * The links of a downloadable product whose links are bought separately, posted as `links`. When they are not, core
 * adds every link on its own and there is nothing to choose.
 */
class DownloadableSection implements SectionInterface
{
    /**
     * @param \Magento\Framework\Pricing\PriceCurrencyInterface $priceCurrency
     */
    public function __construct(private readonly PriceCurrencyInterface $priceCurrency)
    {
    }

    /**
     * @param \Magento\Catalog\Model\Product $product
     * @param \Magento\Store\Api\Data\StoreInterface $store
     * @return array<string, mixed>|null
     */
    public function describe(Product $product, StoreInterface $store): ?array
    {
        $type = $product->getTypeInstance();
        if (!$type instanceof DownloadableType || !$product->getLinksPurchasedSeparately()) {
            return null;
        }

        $links = [];
        foreach ($type->getLinks($product) as $link) {
            $links[] = [
                'id' => (string) $link->getId(),
                'title' => (string) $link->getTitle(),
                'price' => $this->priceCurrency->format((float) $link->getPrice(), false, 2, (int) $store->getId()),
            ];
        }

        return ['kind' => 'downloadable', 'title' => (string) $product->getLinksTitle(), 'links' => $links];
    }
}
