<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Sitemap;

use Magento\Sitemap\Model\ItemProvider\ConfigReaderInterface;
use Magento\Sitemap\Model\ItemProvider\ItemProviderInterface;
use Magento\Sitemap\Model\SitemapItemInterfaceFactory;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;
use Nebula\LandingPage\Model\StoreUrlKey;

/**
 * Puts live landing pages in the XML sitemap.
 *
 * A page is listed only when it would actually render: enabled, in this store view, inside its
 * campaign window, and not marked noindex. Listing a page the crawler is told not to index is a
 * contradiction that costs crawl budget and invites a manual action.
 */
class ItemProvider implements ItemProviderInterface
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly SitemapItemInterfaceFactory $itemFactory,
        private readonly ConfigReaderInterface $configReader,
        private readonly PageAvailability $availability,
        private readonly StoreUrlKey $storeUrlKey
    ) {
    }

    /**
     * @return \Magento\Sitemap\Model\SitemapItemInterface[]
     */
    public function getItems($storeId): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addStoreFilter((int) $storeId);

        $items = [];
        foreach ($collection as $page) {
            /** @var LandingPageInterface $page */
            if (!$this->availability->isAvailable($page, (int) $storeId)) {
                continue;
            }

            if (str_contains(strtoupper($page->getRobots()), 'NOINDEX')) {
                continue;
            }

            $items[] = $this->itemFactory->create([
                'url' => $this->storeUrlKey->for($page, (int) $storeId),
                'updatedAt' => $page->getUpdatedAt(),
                'images' => null,
                'priority' => $this->configReader->getPriority((int) $storeId),
                'changeFrequency' => $this->configReader->getChangeFrequency((int) $storeId),
            ]);
        }

        return $items;
    }
}
