<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\DataProvider;

use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Customer\Model\GroupManagement;
use Magento\Customer\Model\ResourceModel\GroupExcludedWebsiteRepository;
use Magento\Store\Model\StoresConfig;
use Nebula\Component\Api\V1\FormDataProviderInterface;

class CustomerGroupProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly GroupRepositoryInterface $groupRepository,
        private readonly GroupExcludedWebsiteRepository $excludedWebsiteRepository,
        private readonly StoresConfig $storesConfig
    ) {
    }

    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;

        if ($entityId === null) {
            return [];
        }

        $groupId = (int) $entityId;
        $group = $this->groupRepository->getById($groupId);

        // getCustomerGroupExcludedWebsites returns a flat array of website IDs, not website objects.
        $excludedWebsiteIds = array_map(
            static fn ($websiteId): string => (string) $websiteId,
            $this->excludedWebsiteRepository->getCustomerGroupExcludedWebsites($groupId)
        );

        $data = [
            'code' => $group->getCode(),
            'tax_class' => $group->getTaxClassId(),
            'customer_group_excluded_websites' => $excludedWebsiteIds,
        ];

        /*
         * Two groups cannot be deleted, and the form offered a Delete button for both.
         *
         * NOT LOGGED IN is the identity every guest carries; it is group 0 and the
         * catalogue's price rules key off it. And whichever group is configured as
         * `customer/create_account/default_group` is what a new account is assigned,
         * so removing it leaves registration with nowhere to put people.
         *
         * The second is read from config rather than named, because the group that
         * holds that role differs per install — on this one it is "Particulier",
         * which is the name the issue reports, and on the next it will not be. This
         * is the same test core's own guard uses (`Model\Group::usesAsDefault()`
         * reads the same path), so the button and the controller agree instead of
         * the admin finding out by pressing it.
         *
         * Chrome only, as `Form::isDeletable()` says: the resource model still
         * refuses, and this does not become the place that decides.
         */
        $defaultGroupIds = array_map('intval', $this->storesConfig->getStoresConfigByPath(
            GroupManagement::XML_PATH_DEFAULT_ID
        ));

        if ($groupId === GroupInterface::NOT_LOGGED_IN_ID) {
            $data['_can_delete'] = false;
            $data['_notices'] = [[
                'type' => 'info',
                'message' => (string) __('Every guest belongs to this group, so it cannot be deleted.'),
            ]];
        } elseif (in_array($groupId, $defaultGroupIds, true)) {
            $data['_can_delete'] = false;
            $data['_notices'] = [[
                'type' => 'info',
                'message' => (string) __(
                    'New accounts are assigned to this group, so it cannot be deleted. '
                    . 'Choose a different default under Stores > Configuration > Customers > '
                    . 'Customer Configuration to free it.'
                ),
            ]];
        }

        return $data;
    }
}
