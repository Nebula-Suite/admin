<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Framework\DataObject;
use Magento\Store\Model\ResourceModel\Store\Collection;

/**
 * Store views by name or code, under `store`. The admin store (id 0) is left out by the
 * collection itself.
 */
class StoreViewSource extends AbstractRecordSource
{
    /** `Magento\Backend\Controller\Adminhtml\System\Store`, which its EditStore action inherits. */
    public function getAclResource(): string
    {
        return 'Magento_Backend::store';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    protected function getIdField(): string
    {
        return 'main_table.store_id';
    }

    protected function getSearchFields(): array
    {
        return ['main_table.name', 'main_table.code'];
    }

    protected function getSortField(): string
    {
        return 'main_table.sort_order';
    }

    protected function getRoute(): string
    {
        return 'adminhtml/system_store/editStore';
    }

    protected function getRouteParam(): string
    {
        return 'store_id';
    }

    protected function describe(DataObject $entity): array
    {
        return [
            'label' => (string) $entity->getData('name'),
            'meta' => implode(' · ', array_filter([
                (string) $entity->getData('code'),
                $entity->getData('is_active') ? '' : (string) __('Disabled'),
            ])),
        ];
    }
}
