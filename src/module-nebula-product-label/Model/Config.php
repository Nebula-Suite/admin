<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public const XML_PATH_ENABLED = 'nebula_product_label/general/enabled';
    public const XML_PATH_MAX_PER_POSITION = 'nebula_product_label/general/max_per_position';

    private const MAX_PER_POSITION_LIMIT = 10;

    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * How many labels one corner shows, clamped to 1..10 so a typo cannot hide or flood a corner.
     *
     * @param int|null $storeId
     * @return int
     */
    public function maxPerPosition(?int $storeId = null): int
    {
        $value = (int) $this->scopeConfig->getValue(self::XML_PATH_MAX_PER_POSITION, ScopeInterface::SCOPE_STORE, $storeId);

        return max(1, min(self::MAX_PER_POSITION_LIMIT, $value ?: 2));
    }
}
