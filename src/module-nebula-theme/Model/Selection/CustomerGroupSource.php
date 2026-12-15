<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Selection;

use Magento\Customer\Model\ResourceModel\Group\Collection;
use Magento\Framework\DataObject;

/**
 * Customer groups by name, under `customer_group`.
 */
class CustomerGroupSource extends AbstractRecordSource
{
    /** `Magento\Customer\Controller\Adminhtml\Group`, which its Edit action inherits. */
    public function getAclResource(): string
    {
        return 'Magento_Customer::group';
    }

    protected function getCollectionName(): string
    {
        return Collection::class;
    }

    protected function getIdField(): string
    {
        return 'customer_group_id';
    }

    protected function getSearchFields(): array
    {
        return ['customer_group_code'];
    }

    protected function getSortField(): string
    {
        return 'customer_group_code';
    }

    protected function getRoute(): string
    {
        return 'customer/group/edit';
    }

    protected function getRouteParam(): string
    {
        return 'id';
    }

    protected function describe(DataObject $entity): array
    {
        return [
            'label' => (string) $entity->getData('customer_group_code'),
            'meta' => '',
        ];
    }
}
