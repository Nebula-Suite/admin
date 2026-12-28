<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Dashboard\Service;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Theme\Api\V1\DashboardScopeInterface;

/**
 * The scope in the page URL: the period of the scope bar, and the `store`, `website` or `group`
 * that Magento's store switcher sets. Anything unknown falls back to the default.
 */
class RequestScope implements DashboardScopeInterface
{
    public const PARAM_PERIOD = 'dashboard_period';
    public const PERIODS = [7, 30, 90, 365];
    public const DEFAULT_PERIOD = 30;

    public function __construct(
        private readonly RequestInterface $request,
        private readonly StoreManagerInterface $storeManager,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPeriodDays(): int
    {
        $days = $this->id(self::PARAM_PERIOD);

        return in_array($days, self::PERIODS, true) ? $days : self::DEFAULT_PERIOD;
    }

    /**
     * @inheritDoc
     */
    public function getStoreIds(): ?array
    {
        $storeId = $this->id('store');
        if ($storeId > 0) {
            return isset($this->storeManager->getStores()[$storeId]) ? [$storeId] : null;
        }

        try {
            $owner = match (true) {
                $this->id('website') > 0 => $this->storeManager->getWebsite($this->id('website')),
                $this->id('group') > 0 => $this->storeManager->getGroup($this->id('group')),
                default => null,
            };
        } catch (LocalizedException) {
            return null;
        }

        return $owner === null ? null : array_values(array_map('intval', $owner->getStoreIds()));
    }

    private function id(string $param): int
    {
        $value = $this->request->getParam($param);

        return is_scalar($value) ? (int) $value : 0;
    }
}
