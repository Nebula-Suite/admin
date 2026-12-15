<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\ViewModel;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Component\Model\BaseCurrencySymbol;
use Nebula\Merchandiser\Api\V1\StoreOrderInterface;
use Nebula\Merchandiser\Model\Assignment\Reader;
use Nebula\Merchandiser\Model\Preference\UserPreferences;
use Nebula\Merchandiser\Model\Strategy\LockedStrategies;
use Nebula\Merchandiser\Model\Strategy\StrategyPool;

/**
 * Everything the merchandiser page needs on first render: the category, the
 * first page of assignments, the effective preferences, the strategies on offer,
 * the sort-order warning and, where store views can have an order of their own,
 * the store view switcher.
 */
class Merchandiser implements ArgumentInterface
{
    private ?Category $category = null;

    public function __construct(
        private readonly RequestInterface $request,
        private readonly CategoryFactory $categoryFactory,
        private readonly Reader $reader,
        private readonly UserPreferences $preferences,
        private readonly StrategyPool $strategies,
        private readonly UrlInterface $urlBuilder,
        private readonly LockedStrategies $lockedStrategies,
        private readonly BaseCurrencySymbol $currencySymbol,
        private readonly StoreOrderInterface $storeOrder,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function getCategoryId(): int
    {
        return max(0, (int) $this->request->getParam('id', 0));
    }

    /**
     * @return string the symbol the picker prints before a product's price
     */
    public function getCurrencySymbol(): string
    {
        return $this->currencySymbol->get();
    }

    public function getStoreId(): int
    {
        return max(0, (int) $this->request->getParam('store', 0));
    }

    public function getCategory(): ?Category
    {
        if ($this->category === null) {
            $categoryId = $this->getCategoryId();
            if ($categoryId <= 0) {
                return null;
            }
            $category = $this->categoryFactory->create()->setStoreId($this->getStoreId())->load($categoryId);
            $this->category = $category->getId() ? $category : null;
        }

        return $this->category;
    }

    /**
     * The category this page came from, so it can be gone back to.
     *
     * Carries the store scope the admin is already in, for the same reason the
     * tab's link out does: silently dropping someone back to All Store Views on
     * the way back is how a merchant edits the wrong scope next.
     */
    public function getCategoryUrl(): string
    {
        $categoryId = $this->getCategoryId();
        if ($categoryId <= 0) {
            return $this->urlBuilder->getUrl('catalog/category');
        }

        return $this->urlBuilder->getUrl('catalog/category/edit', [
            'id' => $categoryId,
            'store' => $this->getStoreId(),
        ]);
    }

    public function getCategoryName(): string
    {
        return (string) ($this->getCategory()?->getName() ?? '');
    }

    public function getAssignedCount(): int
    {
        return $this->getCategory() === null ? 0 : $this->reader->count($this->getCategoryId());
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pageSize: int}
     */
    public function getFirstPage(): array
    {
        if ($this->getCategory() === null) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'pageSize' => 0];
        }

        return $this->reader->page(
            $this->getCategoryId(),
            1,
            $this->getPreferences()['page_size'],
            $this->getStoreId()
        );
    }

    /**
     * @return array<string, bool|int>
     */
    public function getPreferences(): array
    {
        return $this->preferences->effective();
    }

    /**
     * @return array<string, bool|int>
     */
    public function getPreferenceLimits(): array
    {
        return $this->preferences->limits();
    }

    /**
     * @return array<string, string>
     */
    public function getStrategyOptions(): array
    {
        return $this->strategies->options();
    }

    /**
     * Strategies listed as disabled options because this install cannot run them.
     *
     * @return array<string, string>
     */
    public function getLockedStrategyOptions(): array
    {
        return $this->lockedStrategies->options();
    }

    public function getLockedStrategyTag(): string
    {
        return $this->lockedStrategies->getTag();
    }

    /**
     * The sort-order truth: manual position only reaches a shopper when the
     * listing is actually sorted by Position.
     *
     * Returns null when there is nothing to say. Otherwise `sortBy` is what the
     * category sorts by today, and `positionAvailable` says whether a shopper
     * can even choose Position from the sort control. Both false is the worst
     * case and the one nobody warns about: hours of merchandising that no
     * visitor can ever see.
     *
     * @return array{sortBy: string, positionAvailable: bool}|null
     */
    public function getSortOrderWarning(): ?array
    {
        $category = $this->getCategory();
        if ($category === null) {
            return null;
        }

        $default = (string) ($category->getData('default_sort_by') ?: 'position');
        $availableRaw = $category->getData('available_sort_by');
        $available = is_array($availableRaw)
            ? $availableRaw
            : array_filter(explode(',', (string) $availableRaw));
        $positionAvailable = $available === [] || in_array('position', $available, true);

        if ($default === 'position' && $positionAvailable) {
            return null;
        }

        return ['sortBy' => $default, 'positionAvailable' => $positionAvailable];
    }

    /**
     * The scopes the switcher offers: the default order, then every store view,
     * each marked when it has an order of its own.
     *
     * Empty when there is nothing to switch between: store views cannot have an
     * order of their own on this install, or the shop has a single store view. The
     * page then shows no switcher at all, which is how it looked before store
     * orders existed.
     *
     * @return list<array{id: int, label: string, url: string, own: bool, current: bool}>
     */
    public function getStoreScopes(): array
    {
        $switchable = $this->storeOrder->isSupported() && !$this->storeManager->isSingleStoreMode();
        if ($this->getCategory() === null || !$switchable) {
            return [];
        }

        $own = array_flip($this->reader->storesWithOwnOrder($this->getCategoryId()));
        $current = $this->getStoreId();
        $scopes = [[
            'id' => 0,
            'label' => (string) __('Default order'),
            'url' => $this->getScopeUrl(0),
            'own' => false,
            'current' => $current === 0,
        ]];
        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            $scopes[] = [
                'id' => $storeId,
                'label' => (string) $store->getName(),
                'url' => $this->getScopeUrl($storeId),
                'own' => isset($own[$storeId]),
                'current' => $current === $storeId,
            ];
        }

        return $scopes;
    }

    /**
     * Whether the store view the page is in has an order of its own.
     */
    public function hasOwnOrder(): bool
    {
        return $this->getCategory() !== null && $this->reader->hasOwnOrder($this->getCategoryId(), $this->getStoreId());
    }

    /**
     * Where "Reset to default order" posts.
     */
    public function getResetUrl(): string
    {
        return $this->urlBuilder->getUrl('nebula/merchandiser/reset');
    }

    private function getScopeUrl(int $storeId): string
    {
        return $this->urlBuilder->getUrl('nebula/merchandiser/index', [
            'id' => $this->getCategoryId(),
            'store' => $storeId,
        ]);
    }
}
