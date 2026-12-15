<?php

declare(strict_types=1);

namespace Nebula\Store\Model\DataProvider;

use Magento\Store\Model\WebsiteFactory;
use Nebula\Component\Api\V1\DataProviderInterface;
use Nebula\Store\Model\Source\StoreGroupTree;

class WebsiteProvider implements DataProviderInterface
{
    public function __construct(
        private readonly WebsiteFactory $websiteFactory,
        private readonly StoreGroupTree $storeGroupTree
    ) {
    }

    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        $website = $this->websiteFactory->create();
        $website->load((int) $entityId);

        if (!$website->getId()) {
            return [];
        }

        return [
            'website' => [
                'website_id' => $website->getId(),
                'name' => $website->getName(),
                'code' => $website->getCode(),
                'sort_order' => $website->getSortOrder(),
                'default_group_id' => $website->getDefaultGroupId(),
                'is_default' => $website->getIsDefault(),
            ],
            // Default Store must be a group of *this* website. The definition
            // falls back to the whole ladder for the create page, where there
            // is no website yet to scope to; on an existing record, offering
            // another website's group would write a store tree that
            // contradicts itself. Core scopes it the same way.
            '_options' => [
                'website[default_group_id]' => $this->storeGroupTree->forWebsite((int) $website->getId()),
            ],
        ];
    }
}
