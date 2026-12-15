<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Csv;

use Magento\Store\Model\StoreManagerInterface;

/**
 * Store view codes and ids, in both directions, with "admin" standing for all store views.
 */
class StoreCodes
{
    public function __construct(private readonly StoreManagerInterface $storeManager)
    {
    }

    /**
     * @return array<string, int>
     */
    public function idByCode(): array
    {
        $ids = [];
        foreach ($this->storeManager->getStores(true) as $store) {
            $ids[(string) $store->getCode()] = (int) $store->getId();
        }

        return $ids;
    }

    /**
     * @return array<int, string>
     */
    public function codeById(): array
    {
        return array_flip($this->idByCode());
    }
}
