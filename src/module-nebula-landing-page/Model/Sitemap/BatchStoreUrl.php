<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Sitemap;

use Magento\Sitemap\Model\ItemProvider\ConfigReaderInterface;
use Magento\Sitemap\Model\ItemProvider\StoreUrl;
use Magento\Sitemap\Model\SitemapItemInterfaceFactory;

/**
 * Store URL provider for the batch sitemap that also lists landing pages.
 *
 * Core `Batch\Sitemap` builds its non-product items from three fixed providers and never asks the
 * Composite, so a provider registered there never reaches the cron sitemap. Its store URL slot is
 * the one we can swap through di.xml without touching core.
 */
class BatchStoreUrl extends StoreUrl
{
    public function __construct(
        ConfigReaderInterface $configReader,
        SitemapItemInterfaceFactory $itemFactory,
        private readonly ItemProvider $landingPages
    ) {
        parent::__construct($configReader, $itemFactory);
    }

    /**
     * @param int|string $storeId
     * @return \Magento\Sitemap\Model\SitemapItemInterface[]
     */
    public function getItems($storeId)
    {
        return array_merge(parent::getItems($storeId), $this->landingPages->getItems($storeId));
    }
}
