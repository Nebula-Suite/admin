<?php

declare(strict_types=1);

namespace Nebula\System\Model\Bfcache;

use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Home, the first active category, the first visible product and the cart of the default store view.
 *
 * Paths are built on the web base URL: from the CLI the URL builder inserts the script name when
 * rewrites are off, and the catalog view routes answer with or without URL rewrites.
 */
class PageUrlProvider implements PageUrlProviderInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly CategoryCollectionFactory $categories,
        private readonly ProductCollectionFactory $products
    ) {
    }

    public function getUrls(): array
    {
        $store = $this->storeManager->getDefaultStoreView() ?? $this->storeManager->getStore();
        $base = $store->getBaseUrl(UrlInterface::URL_TYPE_WEB);
        $urls = ['home' => $base];

        $category = $this->categories->create()
            ->setStoreId((int) $store->getId())
            ->addIsActiveFilter()
            ->addFieldToFilter('level', ['gt' => 1])
            ->setPageSize(1)
            ->getFirstItem();
        if ($category->getId()) {
            $urls['category'] = $base . 'catalog/category/view/id/' . $category->getId() . '/';
        }

        $product = $this->products->create()
            ->setStoreId((int) $store->getId())
            ->addAttributeToFilter('status', ['eq' => Status::STATUS_ENABLED])
            ->addAttributeToFilter('visibility', ['in' => [Visibility::VISIBILITY_BOTH, Visibility::VISIBILITY_IN_CATALOG]])
            ->setPageSize(1)
            ->getFirstItem();
        if ($product->getId()) {
            $urls['product'] = $base . 'catalog/product/view/id/' . $product->getId() . '/';
        }

        $urls['cart'] = $base . 'checkout/cart/';

        return $urls;
    }
}
