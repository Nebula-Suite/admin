<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Menu;

use Magento\Framework\Url\EncoderInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The storefront links in the admin menu: every active store view, grouped by website.
 *
 * @phpstan-type StoreViewLink array{code: string, name: string, url: string}
 * @phpstan-type StoreViewGroup array{label: string, views: list<StoreViewLink>}
 */
class StoreViewLinks
{
    /** With a single store view the "View Storefront" link in the user menu is enough. */
    private const MINIMUM_VIEWS = 2;

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly EncoderInterface $urlEncoder
    ) {
    }

    /**
     * @return list<StoreViewGroup> Empty when there is nothing to choose from. The label is empty
     *     when there is only one group.
     */
    public function getGroups(): array
    {
        $views = $this->getActiveViews();
        if (count($views) < self::MINIMUM_VIEWS) {
            return [];
        }

        $baseUrls = array_map(fn (Store $view): string => $this->getBaseUrl($view), $views);
        $useCount = array_count_values($baseUrls);
        $labels = $this->getLabels($views);

        $groups = [];
        foreach ($views as $index => $view) {
            $groupId = (int) $view->getStoreGroupId();
            $groups[$groupId] ??= ['label' => $labels[$groupId], 'views' => []];
            $groups[$groupId]['views'][] = [
                'code' => (string) $view->getCode(),
                'name' => (string) $view->getName(),
                'url' => $useCount[$baseUrls[$index]] > 1
                    ? $this->getSwitchUrl($view, $baseUrls[$index])
                    : $baseUrls[$index],
            ];
        }

        return array_values($groups);
    }

    /**
     * Changes when a store view is added, renamed, moved, switched on or off. Config changes, such
     * as a base URL, clean the rendered menu through SidebarCache.
     */
    public function getStateKey(): string
    {
        $state = [];
        foreach ($this->getActiveViews() as $view) {
            $groupId = (int) $view->getStoreGroupId();
            $state[] = [
                $view->getCode(),
                $view->getName(),
                $groupId,
                $this->storeManager->getGroup((string) $groupId)->getName(),
                $this->storeManager->getWebsite($view->getWebsiteId())->getName(),
            ];
        }

        return hash('sha256', (string) json_encode($state, JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @return list<Store> By store, and within a store by sort order, like Magento's own switcher.
     */
    private function getActiveViews(): array
    {
        $views = array_values(array_filter(
            $this->storeManager->getStores(),
            static fn (StoreInterface $view): bool => $view instanceof Store && (bool) $view->getIsActive()
        ));
        $groups = [];
        foreach ($views as $view) {
            $groups[(int) $view->getStoreGroupId()] ??= count($groups);
        }
        $rank = static fn (Store $view): array => [
            $groups[(int) $view->getStoreGroupId()],
            (int) $view->getData('sort_order'),
        ];
        usort($views, static fn (Store $a, Store $b): int => $rank($a) <=> $rank($b));

        return $views;
    }

    /**
     * The website name, followed by the store name on a website with more than one store.
     *
     * @param list<Store> $views
     * @return array<int, string> By store group id.
     */
    private function getLabels(array $views): array
    {
        $websites = [];
        foreach ($views as $view) {
            $websites[(int) $view->getStoreGroupId()] = (int) $view->getWebsiteId();
        }
        $groupsPerWebsite = array_count_values($websites);

        $labels = [];
        foreach ($websites as $groupId => $websiteId) {
            $label = (string) $this->storeManager->getWebsite($websiteId)->getName();
            if ($groupsPerWebsite[$websiteId] > 1) {
                $label .= ': ' . $this->storeManager->getGroup((string) $groupId)->getName();
            }
            $labels[$groupId] = count($websites) > 1 ? $label : '';
        }

        return $labels;
    }

    private function getBaseUrl(Store $view): string
    {
        return $view->getBaseUrl(UrlInterface::URL_TYPE_LINK, $view->isFrontUrlSecure());
    }

    /**
     * Store views on the same address are told apart by a cookie, which Magento's own switcher sets.
     */
    private function getSwitchUrl(Store $view, string $baseUrl): string
    {
        return $baseUrl . 'stores/store/switch/?' . http_build_query([
            StoreManagerInterface::PARAM_NAME => $view->getCode(),
            '___from_store' => $view->getCode(),
            'uenc' => $this->urlEncoder->encode($baseUrl),
        ]);
    }
}
