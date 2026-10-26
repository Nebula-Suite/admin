<?php

declare(strict_types=1);

namespace Nebula\LandingPage\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * One row per store view for the per view URL key inputs.
 *
 * Every view is listed, not only the assigned ones, because the store multiselect above can change
 * without a reload. A key for a view the page is not saved in is dropped by StoreUrlKey::fill().
 */
class PageStoreUrlKeys implements ArgumentInterface
{
    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /**
     * @param array<int|string, string>|null $storeUrlKeys the views' own keys, as the form provider sends them
     * @return array<int, array{store_id: int, label: string, url_key: string}>
     */
    public function getRows(?array $storeUrlKeys): array
    {
        $rows = [];

        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            $website = $this->storeManager->getWebsite($store->getWebsiteId());

            $rows[] = [
                'store_id' => $storeId,
                'label' => $website->getName() . ' / ' . $store->getName(),
                'url_key' => (string) ($storeUrlKeys[$storeId] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * A single store view has nothing to override: the default key is its key.
     */
    public function isSingleStoreView(): bool
    {
        return count($this->storeManager->getStores()) < 2;
    }
}
