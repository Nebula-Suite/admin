<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;

/**
 * The landing pages a hub page lists, resolved for one store view.
 *
 * A hub is not a second entity. It is a landing page that names other landing pages, so it already
 * has a URL, a store scope, a campaign window, SEO fields and a sitemap entry, and none of that had
 * to be built twice. What the hub adds is the internal linking a set of campaign pages otherwise
 * lacks: the free tier has real url_rewrite rows from the start, but Magento's top menu is built
 * from categories alone, so without a hub a free-tier page is reachable only from whatever the
 * merchant hand-links.
 *
 * Availability is re-checked per child through the same PageAvailability the router and the sitemap
 * use. A hub listing a page that 404s is worse than a hub listing nothing, and a child can be
 * disabled or fall out of its window long after the hub was last saved.
 */
class HubPages
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly PageAvailability $availability,
        private readonly PageHeading $pageHeading,
        private readonly StoreUrlKey $storeUrlKey
    ) {
    }

    /**
     * @return array<int, array{page_id: int, title: string, url_key: string, description: string}>
     */
    public function forPage(LandingPageInterface $page, int $storeId): array
    {
        $childIds = $page->getHubPageIds();

        if ($childIds === []) {
            return [];
        }

        // main_table qualifies page_id because addStoreFilter joins a table that also has one,
        // and an unqualified column is an SQL error rather than a silently wrong result.
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('main_table.' . LandingPageInterface::PAGE_ID, ['in' => $childIds])
            ->addStoreFilter($storeId);

        $byId = [];
        foreach ($collection as $child) {
            /** @var LandingPageInterface $child */
            if (!$this->availability->isAvailable($child, $storeId)) {
                continue;
            }

            $byId[(int) $child->getPageId()] = [
                'page_id' => (int) $child->getPageId(),
                'title' => $this->pageHeading->for($child),
                'url_key' => $this->storeUrlKey->for($child, $storeId),
                'description' => (string) $child->getMetaDescription(),
            ];
        }

        // The collection answers in its own order; the merchant's is the one that matters.
        $ordered = [];
        foreach ($childIds as $childId) {
            if (isset($byId[$childId])) {
                $ordered[] = $byId[$childId];
            }
        }

        return $ordered;
    }

    /**
     * Every hub that lists the page, live or not, in any store view.
     *
     * @return int[]
     */
    public function listingIds(LandingPageInterface $page): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addListsPageFilter((int) $page->getPageId());

        return array_map('intval', $collection->getAllIds());
    }

    /**
     * The hub a page sits under in its breadcrumb: the oldest live hub that lists it in this store.
     *
     * A page can be listed by several hubs, but a breadcrumb names one parent. The oldest is the
     * stable choice, so adding a new hub later does not move the trail of every page it lists.
     *
     * @return array{page_id: int, title: string, url_key: string}|null
     */
    public function parentOf(LandingPageInterface $page, int $storeId): ?array
    {
        $collection = $this->collectionFactory->create();
        $collection->addListsPageFilter((int) $page->getPageId())
            ->addStoreFilter($storeId);

        foreach ($collection as $hub) {
            /** @var LandingPageInterface $hub */
            $isSelf = (int) $hub->getPageId() === (int) $page->getPageId();
            if ($isSelf || !$this->availability->isAvailable($hub, $storeId)) {
                continue;
            }

            return [
                'page_id' => (int) $hub->getPageId(),
                'title' => $this->pageHeading->for($hub),
                'url_key' => $this->storeUrlKey->for($hub, $storeId),
            ];
        }

        return null;
    }
}
