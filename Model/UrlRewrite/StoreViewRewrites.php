<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\UrlRewrite;

use Magento\Store\Api\StoreRepositoryInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;

/**
 * Gives enabled "All store views" pages their rewrite in store views that did not exist when the
 * page was saved. RewriteSync only runs on save, so without this a later store view 404s them all.
 */
class StoreViewRewrites
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly StoreRepositoryInterface $storeRepository,
        private readonly RewriteSync $rewriteSync
    ) {
    }

    /**
     * @return int pages that now route in the store view
     */
    public function write(int $storeId): int
    {
        if ($storeId <= 0) {
            return 0;
        }

        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('is_active', 1);
        $collection->addStoreFilter($storeId);

        $written = 0;
        foreach ($collection as $page) {
            if (!in_array(0, $page->getStoreIds(), true)) {
                continue;
            }

            if ($this->rewriteSync->syncStoreView($page, $storeId)) {
                $written++;
            }
        }

        return $written;
    }

    /**
     * Every store view, for installs that already have views without the rewrites.
     *
     * @return int rewrites written
     */
    public function writeAll(): int
    {
        $written = 0;
        foreach ($this->storeRepository->getList() as $store) {
            $written += $this->write((int) $store->getId());
        }

        return $written;
    }
}
