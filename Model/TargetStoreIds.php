<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model;

use Magento\Store\Api\StoreRepositoryInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

/**
 * The concrete store views a page is published in.
 *
 * Store 0 on the entity means "every store view", which neither url_rewrite nor the per view URL
 * key table can express, so it is expanded here. One expansion for both, so the rewrites and the
 * URL keys can never disagree about which views a page lives in.
 */
class TargetStoreIds
{
    public function __construct(private readonly StoreRepositoryInterface $storeRepository)
    {
    }

    /**
     * @return int[]
     */
    public function for(LandingPageInterface $page): array
    {
        $assigned = $page->getStoreIds();

        if ($assigned === []) {
            return [];
        }

        if (in_array(0, $assigned, true)) {
            $all = [];
            foreach ($this->storeRepository->getList() as $store) {
                $storeId = (int) $store->getId();
                if ($storeId > 0) {
                    $all[] = $storeId;
                }
            }

            return $all;
        }

        return array_values(array_filter($assigned, static fn (int $id): bool => $id > 0));
    }
}
