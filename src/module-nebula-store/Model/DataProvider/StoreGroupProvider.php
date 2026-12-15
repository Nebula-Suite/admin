<?php

declare(strict_types=1);

namespace Nebula\Store\Model\DataProvider;

use Magento\Store\Model\Group;
use Magento\Store\Model\GroupFactory;
use Nebula\Component\Api\V1\DataProviderInterface;

class StoreGroupProvider implements DataProviderInterface
{
    public function __construct(
        private readonly GroupFactory $groupFactory
    ) {
    }

    /**
     * Store views belonging to one group, as option rows.
     *
     * @return list<array{value: string, label: string}>
     */
    private function storeViewOptions(Group $group): array
    {
        $rows = [];
        foreach ($group->getStores() as $store) {
            $rows[] = ['value' => (string) $store->getId(), 'label' => (string) $store->getName()];
        }

        return $rows;
    }

    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        $group = $this->groupFactory->create();
        $group->load((int) $entityId);

        if (!$group->getId()) {
            return [];
        }

        return [
            'group' => [
                'group_id' => $group->getId(),
                'website_id' => $group->getWebsiteId(),
                'name' => $group->getName(),
                'code' => $group->getCode(),
                'root_category_id' => $group->getRootCategoryId(),
                'default_store_id' => $group->getDefaultStoreId(),
            ],
            // Default Store View must be a view of *this* group; the whole
            // ladder the definition falls back to on create would let an
            // admin point a store at a view under a different store.
            '_options' => [
                'group[default_store_id]' => $this->storeViewOptions($group),
            ],
        ];
    }
}
