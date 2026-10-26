<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * The hreflang alternates of a landing page: one URL per language it is live in, plus x-default.
 *
 * Grouping is automatic: a page assigned to several store views is one page, so its alternates are
 * those views. Only views where the page would render count, so no alternate points at a 404.
 * Alternates are left out unless the page is its own canonical, since hreflang next to a canonical
 * pointing elsewhere sends search engines conflicting signals.
 */
class Hreflang
{
    private const LOCALE_PATH = 'general/locale/code';

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly TargetStoreIds $targetStoreIds,
        private readonly StoreUrlKey $storeUrlKey,
        private readonly PageAvailability $availability
    ) {
    }

    /**
     * @param LandingPageInterface $page
     * @return array<string, string> URL by hreflang value, x-default last; empty when the page lives in one language only
     */
    public function for(LandingPageInterface $page): array
    {
        $notSelf = [LandingPageInterface::CANONICAL_NONE, LandingPageInterface::CANONICAL_CUSTOM];
        if (in_array($page->getCanonicalMode(), $notSelf, true)) {
            return [];
        }

        $currentId = (int) $this->storeManager->getStore()->getId();
        $byLanguage = [];
        $urlByStore = [];

        foreach ($this->liveStores($page) as $store) {
            $storeId = (int) $store->getId();
            $language = $this->language($storeId);
            if ($language === '') {
                continue;
            }

            $url = $store->getBaseUrl() . $this->storeUrlKey->for($page, $storeId);
            $urlByStore[$storeId] = $url;

            // Two views sharing a language are one alternate; the view being rendered wins, so the
            // page lists itself.
            if (!isset($byLanguage[$language]) || $storeId === $currentId) {
                $byLanguage[$language] = $url;
            }
        }

        if (count($byLanguage) < 2) {
            return [];
        }

        $default = $this->defaultStoreId();
        if ($default !== null && isset($urlByStore[$default])) {
            $byLanguage['x-default'] = $urlByStore[$default];
        }

        return $byLanguage;
    }

    /**
     * @param LandingPageInterface $page
     * @return StoreInterface[]
     */
    private function liveStores(LandingPageInterface $page): array
    {
        $stores = [];

        foreach ($this->targetStoreIds->for($page) as $storeId) {
            try {
                $store = $this->storeManager->getStore($storeId);
            } catch (NoSuchEntityException) {
                continue;
            }

            if ($store instanceof Store && !$store->isActive()) {
                continue;
            }

            if ($this->availability->isAvailable($page, $storeId)) {
                $stores[] = $store;
            }
        }

        return $stores;
    }

    /**
     * @param int $storeId
     * @return string BCP 47 tag such as nl-NL, from the store view's locale
     */
    private function language(int $storeId): string
    {
        $locale = (string) $this->scopeConfig->getValue(self::LOCALE_PATH, ScopeInterface::SCOPE_STORE, $storeId);

        return str_replace('_', '-', $locale);
    }

    /**
     * @return int|null
     */
    private function defaultStoreId(): ?int
    {
        $default = $this->storeManager->getDefaultStoreView();

        return $default === null ? null : (int) $default->getId();
    }
}
