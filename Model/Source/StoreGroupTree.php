<?php

declare(strict_types=1);

namespace Nebula\Store\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Store\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Store\Model\ResourceModel\Website\CollectionFactory as WebsiteCollectionFactory;

/**
 * The website / store-group ladder, with the groups selectable.
 *
 * The sibling of `nebula.store.view`, one rung shorter. That one bottoms out
 * at store views and makes groups headers; this one bottoms out at groups,
 * which is what a store view's parent picker and a website's Default Store
 * need. `System\Store` has no method for it — core builds the same list by
 * hand in `Block\System\Store\Edit\Form\Store::_getStoreGroups()`.
 *
 * A website with no groups is still listed, as a header on its own. Hiding it
 * would leave an admin who has just created a website unable to see why their
 * new store is not offered under it.
 *
 * Registered as alias `nebula.store.group` in NebulaStore/etc/adminhtml/di.xml.
 */
class StoreGroupTree implements OptionSourceInterface
{
    public function __construct(
        private readonly WebsiteCollectionFactory $websiteCollectionFactory,
        private readonly GroupCollectionFactory $groupCollectionFactory
    ) {
    }

    /**
     * @return list<array{value: ?string, label: string, depth: int, group?: bool}>
     */
    public function toOptionArray(): array
    {
        $groupsByWebsite = [];
        foreach ($this->groupCollectionFactory->create() as $group) {
            $groupsByWebsite[(int) $group->getWebsiteId()][] = $group;
        }

        $rows = [];
        foreach ($this->websiteCollectionFactory->create() as $website) {
            $rows[] = [
                'value' => null,
                'label' => (string) $website->getName(),
                'depth' => 0,
                'group' => true,
            ];

            foreach ($groupsByWebsite[(int) $website->getId()] ?? [] as $group) {
                $rows[] = [
                    'value' => (string) $group->getId(),
                    'label' => (string) $group->getName(),
                    'depth' => 1,
                ];
            }
        }

        return $rows;
    }

    /**
     * The groups of one website, flat — for a form whose record already fixes
     * the website, where the ladder would only offer choices that corrupt the
     * store tree.
     *
     * @return list<array{value: string, label: string}>
     */
    public function forWebsite(int $websiteId): array
    {
        $collection = $this->groupCollectionFactory->create()->addFieldToFilter('website_id', $websiteId);

        $rows = [];
        foreach ($collection as $group) {
            $rows[] = ['value' => (string) $group->getId(), 'label' => (string) $group->getName()];
        }

        return $rows;
    }
}
